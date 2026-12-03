#!/usr/bin/env python3
"""Federal Constitutional Court of Pakistan judgments and orders (https://fccp.gov.pk/judgements).

The page is a React app that fills its table from the court's own public JSON API, which this
scraper calls directly (no browser, no captcha):

  GET /api/public/site/publications/judgement?size=200[&cursor=…]   judgments (cursor paging)
  GET /api/public/site/publications/order?size=200[&cursor=…]       orders
  GET /api/public/site/files/<sha256>                                the PDF (the DOWNLOAD button)

Each item: body.title (the case number, e.g. "F.C.P.L.A. No. 2083 of 2026"), body.authors (author
judge), body.tagline, body.approvedForReporting, body.issuedAt (upload time), body.file (PDF id).
The listing has no party names: they are read from the first page of the PDF ("… Petitioner(s)
Versus … Respondent(s)"), and the bench (D.B. when two or more judges are "Present:"). Decision
date from the "Date of Decision/Judgment/Announcement" line in the PDF. Uploaded date = the day the
scraper runs. Only judgments the site does not have yet are sent, oldest first; every run also
backfills judgments on the site without a stored PDF or text. See docs/judgment-automation.md.
"""

from __future__ import annotations

import argparse
import logging
import re
from dataclasses import replace
from datetime import date, datetime, timedelta
from pathlib import Path

import requests
from dotenv import load_dotenv

from scraper_common import MONTHS, JudgmentRecord, Pipeline, Settings, build_session, clean_text, configure_logging, parse_date, single_instance_lock, slugify

BASE_DIR = Path(__file__).resolve().parent
STORAGE = BASE_DIR / "storage"
SITE = "https://fccp.gov.pk"
SOURCE_URL = f"{SITE}/judgements"
API = f"{SITE}/api/public/site"
KINDS = {"judgement": "Judgment", "order": "Order"}
PAGE_SIZE = 200
UNKNOWN_BENCH = "Federal Constitutional Court of Pakistan"

logger = logging.getLogger("fcc_scraper")

# "C.P.L.A. No. 2083 of 2026" -> "C.P.L.A."; "Civil Appeal-1243-2020-Order" -> "Civil Appeal".
CASE_TYPE = re.compile(r"^\s*(?P<type>.+?)\s*(?:\bNos?\b\.?|[\s.\-]*\d)", flags=re.IGNORECASE)
# First-page layout parsing (party names, bench, decision date): see parties_from_text().
VERSUS = re.compile(r"(?:^|\s)(?:versus|vs\.?|v/s)(?:\s|$)", flags=re.IGNORECASE)
MARKER = re.compile(r"^[\s.…_\-]*(?:petitioner|appellant|applicant|complainant|respondent)s?\s*(?:\(\s*s\s*\))?\s*\.?$|^\(\s*s\s*\)$", flags=re.IGNORECASE)
INLINE_MARKER = re.compile(r"(?:\s*(?:[.…_]{2,}|…)\s*|\s{2,})(?:petitioner|appellant|applicant|complainant|respondent)s?\s*(?:\(\s*s\s*\))?\s*\.?\s*$", flags=re.IGNORECASE)
NOTE = re.compile(r"^(?:[\[(]|[.…\s]{2,})\s*in\b", flags=re.IGNORECASE)
INLINE_NOTE = re.compile(r"\s*(?:[\[(]\s*in\b[^\])]*[\])]?|\b(?i:in)\s+(?:[A-Z][A-Za-z.]*\.?\s*)+(?:Nos?\.?\s*)?\(?s?\)?\.?\s*\d.*)\s*$")
CASE_NO = re.compile(r"\bof\s+(?:19|20)\d{2}\b|\b(?:Nos?|No\(s\))\s*\.?\s*[A-Z]?-?\d|\d+(?:-[A-Z])?\s*(?:/|\bof\b)\s*(?:19|20)\d{2}", flags=re.IGNORECASE)
HEADER = re.compile(r"^\s*(?:mr\.?\s*)?justice\b|chief\s+justice|^\s*(?:present|bench|before)\b|jurisdiction\)?\s*$|constitutional\s+court\s+of\s+pakistan", flags=re.IGNORECASE)
COUNSEL = re.compile(r"^\s*(?:for\s+(?:the\s+)?(?:petitioner|appellant|applicant|respondent|complainant)|petitioners?\s*:|appellants?\s*:|date\s+of\s+hearing|research\s+assistance|assisted\s+by)\b|^\s*(?:j\s*u\s*d\s*g\s*e?\s*m\s*e\s*n\s*t|o\s*r\s*d\s*e\s*r)(?:\s+of\s+the\s+court)?\s*:?\s*$", flags=re.IGNORECASE)
NUMERIC_DATE = re.compile(r"\b(\d{1,2})\s*[./-]\s*(\d{1,2})\s*[./-]\s*(\d{4})\b")
NAMED_DATE = re.compile(r"\b(\d{1,2})(?:st|nd|rd|th)?\s*(?:of\s+)?([A-Za-z]{3,9})\.?,?\s*(\d{4})\b")
CAPTION = re.compile(r"^(?P<first>[A-Z].{2,200}?)\s+v\.\s+(?P<second>.{3,200})$")
ISSUED: dict[str, str] = {}  # pdf_path -> the court's upload date (a decision cannot be later)


def list_items(session: requests.Session, settings: Settings, kind: str) -> list[dict]:
    """Every published item of one kind, following the API's cursor pages."""
    items: list[dict] = []
    cursor: str | None = None
    while True:
        params: dict[str, object] = {"size": PAGE_SIZE}
        if cursor:
            params["cursor"] = cursor
        response = session.get(f"{API}/publications/{kind}", params=params, timeout=settings.timeout, headers={"Accept": "application/json", "Referer": SOURCE_URL})
        response.raise_for_status()
        data = response.json()
        items.extend(data.get("items") or [])
        cursor = data.get("next")
        if not cursor:
            return items


def pakistan_date(value: object) -> str:
    """The API's UTC time as a date in Pakistan (UTC+5): 2026-07-12T19:00:00Z is 13 July."""
    try:
        moment = datetime.fromisoformat(str(value).replace("Z", "+00:00"))
    except ValueError:
        return ""
    return (moment + timedelta(hours=5)).date().isoformat()


def case_type_of(case_title: str, kind: str) -> str:
    match = CASE_TYPE.match(case_title)
    found = clean_text(match.group("type")) if match else ""
    found = found if found and not found[0].isdigit() and len(found) <= 60 else "Case"
    letters = re.sub(r"[^A-Za-z]", "", found)
    if letters.isupper() and 2 <= len(letters) <= 6:
        found = ".".join(letters) + "."  # CPLA, C.P.L.A, F..C.P.L.A. -> C.P.L.A. / F.C.P.L.A.

    return found if kind == "judgement" else f"{found} (Order)"


def to_record(item: dict, kind: str) -> JudgmentRecord | None:
    body = item.get("body") or {}
    file_id = str(body.get("file") or "").strip()
    case_title = clean_text(body.get("title"))
    if not re.fullmatch(r"[0-9a-f]{64}", file_id) or not case_title:
        return None

    authors = [clean_text(a) for a in body.get("authors") or [] if clean_text(a)]
    pdf_path = f"{API}/files/{file_id}"
    ISSUED[pdf_path] = pakistan_date(body.get("issuedAt"))
    tagline = clean_text(body.get("tagline")) or None

    return JudgmentRecord(
        court="FCC",
        case_type=case_type_of(case_title, kind)[:160],
        case_number=case_title.rstrip(".")[:60],
        title=case_title[:500],  # replaced by the party names from the PDF (see refine)
        judges=(", ".join(authors) or UNKNOWN_BENCH)[:500],
        bench=len(authors) > 1,
        decision_date=None,  # the listing has only the upload time; the date comes from the PDF
        pdf_path=pdf_path,
        source_url=SOURCE_URL,
        slug=(slugify(f"fcc {case_title}")[:150].strip("-") or "judgment"),
        tag_line=tagline,
        is_reported=bool(body.get("approvedForReporting")),
        is_published=True,
    )


def _clean_party(value: str) -> str:
    value = INLINE_MARKER.sub("", value)
    value = INLINE_NOTE.sub("", value)

    return clean_text(value).strip(" ,;:-.…")


def _balance(line: str) -> int:
    """Opening minus closing brackets: > 0 opens a block, < 0 closes one."""
    return line.count("(") + line.count("[") - line.count(")") - line.count("]")


def _block_start(lines: list[str], end: int) -> int:
    """Index of the line that opens the [..] / (..) block closing on lines[end] (at most 8 lines up)."""
    depth = _balance(lines[end])
    for index in range(end - 1, max(-1, end - 9), -1):
        depth += _balance(lines[index])
        if depth >= 0:
            return index
    return end


def parties_from_text(text: str) -> str | None:
    """'A and another v. B and others' from the first page of an FCC judgment or order, or None.

    Layout: Present / judges, case number, an "[against the order …]" block, the petitioner lines
    (with "…Petitioner(s)" or a "(in both cases)" note), "Versus", the respondent lines, then counsel.
    In a judgment that decides several cases only the first case's parties are taken."""
    lines = [line.strip() for line in (text or "")[:6000].splitlines() if line.strip()]
    cut = next((i for i, line in enumerate(lines) if COUNSEL.search(line)), len(lines))
    lines = lines[:cut]
    split = next((i for i, line in enumerate(lines) if VERSUS.search(line)), None)
    if split is None:
        return None
    # Some judgments print the short title as a caption above the parties: "A v. B".
    for line in lines[:split]:
        caption = CAPTION.match(line)
        if caption and not CASE_NO.search(line):
            return f"{_clean_party(caption.group('first'))} v. {_clean_party(caption.group('second'))}"
    before_vs, after_vs = VERSUS.split(lines[split], maxsplit=1)

    # Petitioner side: walk up from "Versus" to the end of the [against …] block or the case number…
    head = lines[:split] + ([before_vs.strip()] if before_vs.strip() else [])
    start = 0
    index = len(head) - 1
    while index >= 0:
        line = head[index]
        if MARKER.search(line) or NOTE.match(line) and _balance(line) == 0:
            index -= 1
            continue
        if _balance(INLINE_MARKER.sub("", line)) < 0:
            opening = _block_start(head, index)
            if NOTE.match(head[opening]):
                index = opening - 1  # a "[in C.P.L.As. …]" note over several lines is skipped
                continue
            start = index + 1  # the end of the "[against the order …]" block
            break
        if HEADER.search(line) or (CASE_NO.search(INLINE_NOTE.sub("", line)) and not line.startswith(("[", "("))):
            start = index + 1
            break
        index -= 1
    # …then read down to the first marker or note: the first group of petitioners.
    first: list[str] = []
    for line in head[start:]:
        if MARKER.search(line) or NOTE.match(line):
            if first:
                break
            continue
        cleaned = _clean_party(line)
        if cleaned:
            first.append(cleaned)
        if INLINE_MARKER.search(line) or INLINE_NOTE.search(line):
            break

    # Respondent side: from "Versus" down to the marker, a note, counsel or the next case.
    second: list[str] = []
    for line in ([after_vs.strip()] if after_vs.strip() else []) + lines[split + 1:split + 8]:
        if MARKER.search(line) or NOTE.match(line):
            if second:
                break
            continue
        if CASE_NO.search(INLINE_NOTE.sub("", line)):
            break
        cleaned = _clean_party(line)
        if cleaned:
            second.append(cleaned)
        if INLINE_MARKER.search(line) or INLINE_NOTE.search(line) or len(second) >= 4:
            break

    petitioner, respondent = clean_text(" ".join(first[-5:])), clean_text(" ".join(second))
    if not (3 <= len(petitioner) <= 300 and 3 <= len(respondent) <= 300) or HEADER.search(petitioner):
        return None

    return f"{petitioner} v. {respondent}"


def bench_size(text: str) -> int:
    """How many judges are listed under "Present:" / "Bench:" on the first page (0 if not found)."""
    lines = [line.strip() for line in (text or "")[:3000].splitlines() if line.strip()]
    for index, line in enumerate(lines[:12]):
        if re.match(r"^(?:present|bench)\b", line, flags=re.IGNORECASE):
            count = 0
            for judge in lines[index + 1:index + 8]:
                if CASE_NO.search(judge) or not re.search(r"justice", judge, flags=re.IGNORECASE):
                    break
                count += 1
            return count
    return 0


def _parse_any_date(value: str) -> str | None:
    found = parse_date(value)
    if found:
        return found
    named = NAMED_DATE.search(value)
    if named and (month := MONTHS.get(named.group(2)[:3].lower())):
        try:
            return date(int(named.group(3)), month, int(named.group(1))).isoformat()
        except ValueError:
            return None
    return None


def decision_date_of(text: str, issued: str | None) -> str | None:
    """The date the judgment was announced: "Announced in Open Court … on 17/11/2026", else the date
    under the signatures at the end ("Islamabad, 10th March, 2026"). Kept only when it falls between
    the court's creation and the day the court uploaded the PDF."""
    tail = (text or "")[-1500:]
    candidates: list[str] = []
    for match in re.finditer(r"announced.{0,120}", tail, flags=re.IGNORECASE | re.DOTALL):
        found = _parse_any_date(match.group(0))
        if found:
            candidates.append(found)
    if not candidates:
        ending = tail[-450:]
        dates = [m.start() for m in NUMERIC_DATE.finditer(ending)] + [m.start() for m in NAMED_DATE.finditer(ending)]
        if dates:
            found = _parse_any_date(ending[max(dates):])
            if found:
                candidates.append(found)
    for found in candidates:
        if "2025-10-01" <= found <= (issued or date.today().isoformat()):
            return found
    return None


def refine(record: JudgmentRecord, text: str) -> JudgmentRecord:
    """Party names (title), the bench and the decision date from the PDF the pipeline has just read."""
    parties = parties_from_text(text)
    if parties:
        record = replace(record, title=parties[:500], slug=(slugify(f"fcc {record.case_number} {parties}")[:150].strip("-") or record.slug))
    if bench_size(text) >= 2:
        record = replace(record, bench=True)
    if not record.decision_date:
        record = replace(record, decision_date=decision_date_of(text, ISSUED.get(record.pdf_path)))

    return record


def collect(session: requests.Session, settings: Settings, kinds: list[str]) -> tuple[list[JudgmentRecord], dict[str, int]]:
    records: list[JudgmentRecord] = []
    groups: dict[str, int] = {}
    for kind in kinds:
        items = list_items(session, settings, kind)
        parsed = [r for r in (to_record(item, kind) for item in items) if r is not None]
        if len(parsed) != len(items):
            logger.warning("%s: %d items, %d without a PDF or case number were skipped.", KINDS[kind], len(items), len(items) - len(parsed))
        logger.info("%ss: %d (%d approved for reporting).", KINDS[kind], len(parsed), sum(r.is_reported for r in parsed))
        records.extend(parsed)
        for record in parsed:
            label = f"{KINDS[kind]}: {record.judges}"
            groups[label] = groups.get(label, 0) + 1

    return records, groups


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Import Federal Constitutional Court of Pakistan judgments and orders.")
    parser.add_argument("--dry-run", action="store_true", help="Test run: counts and what would be imported (storage/dry-run-results.json); nothing is sent.")
    parser.add_argument("--output", type=Path, default=None, help="With --dry-run: save the results to this JSON file instead.")
    parser.add_argument("--kind", choices=["judgement", "order", "all"], default="all", help="Judgments, orders or both (default).")
    parser.add_argument("--limit", type=int, default=None, help="Only process the first N new judgments (oldest first).")
    parser.add_argument("--resend", action="store_true", help="Send every judgment found again (fills empty fields on the site).")
    parser.add_argument("--skip-pdf", action="store_true", help="Do not read PDFs (no party names, cited case law or decision date from the PDF).")
    parser.add_argument("--skip-summary", action="store_true", help="Do not write AI summaries.")
    parser.add_argument("--no-store-pdf", action="store_true", help="Do not download and store the PDF on the site (on by default).")
    parser.add_argument("--no-index-text", action="store_true", help="Do not extract and send full text + keywords (on by default).")
    parser.add_argument("--index-only", action="store_true", help="Only add text + keywords (and the stored PDF) for judgments already on the site.")
    parser.add_argument("--reindex-scanned", action="store_true", help="OCR again the judgments whose text on the site is partial / empty. Needs tesseract.")
    parser.add_argument("--verbose", action="store_true")
    args = parser.parse_args(argv)

    load_dotenv(BASE_DIR / ".env")
    configure_logging(STORAGE, args.verbose)
    settings = Settings.from_env(default_timeout=90)
    kinds = list(KINDS) if args.kind == "all" else [args.kind]

    with single_instance_lock(STORAGE) as acquired:
        if not acquired:
            logger.warning("Another scraper instance is already running; this run will exit.")
            return 0
        try:
            pipeline = Pipeline(settings, STORAGE, read_pdfs=not args.skip_pdf, summaries=not args.skip_summary, index_text=not args.no_index_text, store_pdf=not args.no_store_pdf, refine=refine)
            records, groups = collect(build_session(settings, accept="application/json,*/*;q=0.8"), settings, kinds)
            if not records:
                logger.error("No judgments parsed; the FCC API may have changed or be unavailable.")
                return 1
            return pipeline.run(records, groups=groups, dry_run=args.dry_run, limit=args.limit, resend=args.resend, output=args.output, index_only=args.index_only, reindex_scanned=args.reindex_scanned)
        except Exception:
            logger.exception("Unhandled scraper error.")
            return 1


if __name__ == "__main__":
    raise SystemExit(main())
