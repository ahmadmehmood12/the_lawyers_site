#!/usr/bin/env python3
"""Federal Shariat Court of Pakistan judgments (https://www.federalshariatcourt.gov.pk).

Three judgment lists on the court's site, all read without a browser:

  criminal  https://www.federalshariatcourt.gov.pk/criminaljudgments.html
            the page's table comes from POST judgments_api.php (category=criminal): JSON rows
            {casejno, pn, subject, decidedby, doj, sent, citation, yearj, judgement = PDF path}
  suomoto   https://www.federalshariatcourt.gov.pk/suomoto.html (same API, category=suomoto)
  shariat   https://www.federalshariatcourt.gov.pk/shariatjudgment2.2.php — Shariat petitions, a
            server-rendered table (#jdTable): Sh.P./Ref. No | Party Names | FSC Citation | Decision
            Date | Author Judge | Law Challenged | Remarks | Judgment (?download=ID)

Mapping: case number as listed ("Criminal Appeal No.01/K OF 2022"), case_type from it ("Criminal
Appeal", "Jail Criminal Appeal", "Shariat Petition", …); parties -> title ("VERSUS" -> "v."); the
bench ("Decided by", one judge per line; two or more = D.B.); decision date from the list, else the
"Date of Judgment/Decision" line in the PDF; offence sections / law challenged -> tag_line; remarks
(Shariat petitions) -> remarks; citation ("PLD 1981 FSC115" -> "PLD 1981 FSC 115"). Uploaded date =
the day the scraper runs. Only judgments the site does not have yet are sent, oldest first; every
run also backfills judgments on the site without a stored PDF or text. See docs/judgment-automation.md.
"""

from __future__ import annotations

import argparse
import logging
import re
from datetime import date
from pathlib import Path
from urllib.parse import quote, urljoin

import requests
from bs4 import BeautifulSoup
from dotenv import load_dotenv

from scraper_common import MONTHS, JudgmentRecord, Pipeline, Settings, build_session, clean_text, configure_logging, merge_benches, parse_date, single_instance_lock, slugify

BASE_DIR = Path(__file__).resolve().parent
STORAGE = BASE_DIR / "storage"
SITE = "https://www.federalshariatcourt.gov.pk/"
API_URL = urljoin(SITE, "judgments_api.php")
SOURCES = {
    "criminal": urljoin(SITE, "criminaljudgments.html"),
    "suomoto": urljoin(SITE, "suomoto.html"),
    "shariat": urljoin(SITE, "shariatjudgment2.2.php"),
}
LABELS = {"criminal": "Criminal", "suomoto": "Suo Motu", "shariat": "Shariat Petitions"}
UNKNOWN_BENCH = "Federal Shariat Court"
BROWSER_AGENT = "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36"

logger = logging.getLogger("fsc_scraper")

# "Criminal Appeal No.01/K OF 2022" -> "Criminal Appeal"; "Sh.P.NO.10/I of 2023" -> "Sh.P".
CASE_TYPE = re.compile(r"^\s*(?P<type>[A-Za-z][A-Za-z.()\s]*?)\s*(?:\bN[O0]s?\b\s*\.?|\d)", flags=re.IGNORECASE)
# Letters of the listed type (lower case, no dots/spaces) -> one name for each kind of case.
TYPE_NAMES = {
    "cra": "Criminal Appeal", "crla": "Criminal Appeal", "crlappeal": "Criminal Appeal", "criminalappeal": "Criminal Appeal",
    "jcra": "Jail Criminal Appeal", "jcrla": "Jail Criminal Appeal", "jailcra": "Jail Criminal Appeal", "jailcrlappeal": "Jail Criminal Appeal", "jailcriminalappeal": "Jail Criminal Appeal",
    "crlr": "Criminal Revision", "crr": "Criminal Revision", "criminalrevision": "Criminal Revision", "criminalrevisionpetition": "Criminal Revision",
    "crlref": "Criminal Reference", "criminalreference": "Criminal Reference", "criminalmurderreference": "Criminal Murder Reference",
    "crmsca": "Criminal Misc. Application", "crlmisca": "Criminal Misc. Application",
    "sh": "Shariat Petition", "shp": "Shariat Petition", "shariatpetition": "Shariat Petition", "shmisc": "Shariat Misc. Application",
}
JUDGE = re.compile(r"\bJu[sc]tice[ \t]+(?:Dr\.?[ \t]*|\(R\)[ \t]*)?[A-Z]")
VERSUS = re.compile(r"\s*\b(?:versus|vs\.?|v/s)\s*", flags=re.IGNORECASE)
NAMED_DATE = re.compile(r"\b(\d{1,2})(?:st|nd|rd|th)?\s*(?:of\s+)?([A-Za-z]{3,9})\.?,?\s*(\d{4})\b")


def fsc_date(value: str | None) -> str | None:
    """'31-3-2026', '07-4-2026' or '19 Mar 2025' -> ISO date."""
    found = parse_date(value)
    if found:
        return found
    named = NAMED_DATE.search(value or "")
    if named and (month := MONTHS.get(named.group(2)[:3].lower())):
        try:
            return date(int(named.group(3)), month, int(named.group(1))).isoformat()
        except ValueError:
            return None
    return None


def case_type_of(case_number: str, category: str) -> str:
    match = CASE_TYPE.match(case_number)
    found = clean_text(match.group("type")).strip(" .") if match else ""
    key = re.sub(r"[^a-z]", "", found.lower())
    for candidate in (key, re.sub(r"(?:no|nq|n)$", "", key)):  # "Criminal Appeal NQ", "Sh.P.NO"
        if candidate in TYPE_NAMES:
            return TYPE_NAMES[candidate]
    if key.startswith(("shariatsuo", "suo")):
        return "Shariat Suo Motu"
    if found and len(found) <= 60:
        return " ".join(word if word.isupper() and len(word) <= 4 else word.capitalize() for word in found.split())

    return {"criminal": "Criminal Case", "suomoto": "Shariat Suo Motu", "shariat": "Shariat Petition"}[category]


def tidy_title(value: str | None) -> str:
    """Party names on one line, 'VERSUS' as 'v.'."""
    text = clean_text(value)
    parts = [part.strip(" ,.") for part in VERSUS.split(text) if part.strip(" ,.")]

    return " v. ".join(parts) if len(parts) > 1 else text.strip(" ,")


def tidy_citation(value: str | None) -> str | None:
    text = clean_text(value)
    if not text or text.lower() in {"nil", "n/a", "-"}:
        return None
    text = re.sub(r"\b(FSC|SC|SCMR|PLD|PCrLJ|YLR|MLD|PLJ)(\d)", r"\1 \2", text)

    return text[:120]


def judges_of(value: str | None) -> tuple[str, bool]:
    """One judge per line in 'Decided by'; two or more = Division Bench."""
    names = [clean_text(line).strip(" ,.") for line in re.split(r"[\r\n]+", value or "")]
    names = [name for name in names if name]
    # One name per line, or several on one line ("Mr. Justice A, Mr. Justice B, Chief Justice").
    count = max(len(names), len(JUDGE.findall(value or "")))

    return (", ".join(names) or UNKNOWN_BENCH)[:500], count > 1


def pdf_url(path: str) -> str:
    """'Judgments/Criminal Appeal 07-I of 2024.pdf' -> an absolute, percent-encoded URL."""
    return urljoin(SITE, quote(path.strip().lstrip("/"), safe="/"))


def api_rows(session: requests.Session, settings: Settings, category: str) -> list[dict]:
    """The rows the criminal / suo motu page shows: an empty search returns every judgment."""
    form = {"casejno": "", "pn": "", "judgename": "", "subject": "", "citation": "", "yearj": "", "category": category}
    response = session.post(API_URL, data=form, timeout=settings.timeout, headers={"Accept": "application/json", "Referer": SOURCES[category], "Origin": SITE.rstrip("/")})
    response.raise_for_status()
    data = response.json()
    if not isinstance(data, dict) or data.get("error") or not isinstance(data.get("rows"), list):
        raise ValueError(f"unexpected API answer for {category}: {str(data)[:200]}")

    return data["rows"]


def record_from_api(row: dict, category: str) -> JudgmentRecord | None:
    case_number = clean_text(row.get("casejno")).rstrip(" .")
    title = tidy_title(row.get("pn"))
    path = str(row.get("judgement") or "").strip()
    if not case_number or not title or not path.lower().endswith(".pdf"):
        return None

    judges, bench = judges_of(row.get("decidedby"))
    subject, sections = clean_text(row.get("subject")), clean_text(row.get("sent"))
    tag_line = "; ".join(part for part in (subject, sections) if part) or None

    return JudgmentRecord(
        court="FSC",
        case_type=case_type_of(case_number, category)[:160],
        case_number=case_number[:60],
        title=title[:500],
        judges=judges,
        bench=bench,
        decision_date=fsc_date(row.get("doj")),
        pdf_path=pdf_url(path),
        source_url=SOURCES[category],
        slug=(slugify(f"fsc {case_number} {title}")[:150].strip("-") or "judgment"),
        citation=tidy_citation(row.get("citation")),
        tag_line=tag_line[:1000] if tag_line else None,
        is_reported=True,
        is_published=True,
    )


def shariat_records(session: requests.Session, settings: Settings) -> tuple[list[JudgmentRecord], int]:
    """Shariat petitions from the server-rendered table. Returns (records, rows without a PDF)."""
    response = session.get(SOURCES["shariat"], timeout=settings.timeout)
    response.raise_for_status()
    soup = BeautifulSoup(response.text, "html.parser")
    table = soup.find("table", id="jdTable")
    if table is None:
        raise ValueError("the Shariat petitions table (#jdTable) is missing; the page may have changed")

    records: list[JudgmentRecord] = []
    skipped = 0
    for row in table.select("tbody tr"):
        cells = {cell.get("data-label", "").strip().lower(): cell for cell in row.find_all("td")}
        text = {label: clean_text(cell.get_text(" ")) for label, cell in cells.items()}
        link = next((a["href"] for a in row.select("a[href]") if "download=" in a["href"]), None)
        case_number = text.get("ref. no", "").rstrip(" .")
        title = tidy_title(text.get("party names"))
        if not link or not case_number or not title:
            skipped += 1
            continue
        judges = text.get("author judge") or UNKNOWN_BENCH
        law = text.get("law challenged")
        records.append(JudgmentRecord(
            court="FSC",
            case_type=case_type_of(case_number, "shariat")[:160],
            case_number=case_number[:60],
            title=title[:500],
            judges=judges[:500],
            bench=False,
            decision_date=fsc_date(text.get("decision date")),
            pdf_path=urljoin(SOURCES["shariat"], link),
            source_url=SOURCES["shariat"],
            slug=(slugify(f"fsc {case_number} {title}")[:150].strip("-") or "judgment"),
            citation=tidy_citation(text.get("fsc citation")),
            tag_line=f"Law challenged: {law}"[:1000] if law else None,
            remarks=text.get("remarks") or None,
            is_reported=True,
            is_published=True,
        ))

    return records, skipped


def collect(session: requests.Session, settings: Settings, categories: list[str]) -> tuple[list[JudgmentRecord], dict[str, int]]:
    records: list[JudgmentRecord] = []
    groups: dict[str, int] = {}
    for category in categories:
        try:
            if category == "shariat":
                parsed, skipped = shariat_records(session, settings)
                total = len(parsed) + skipped
            else:
                rows = api_rows(session, settings, category)
                parsed = [r for r in (record_from_api(row, category) for row in rows) if r is not None]
                total, skipped = len(rows), len(rows) - len(parsed)
        except (requests.RequestException, ValueError) as exc:
            logger.error("%s: could not load (%s).", LABELS[category], exc)
            continue
        if skipped:
            logger.warning("%s: %d rows, %d without a PDF, case number or parties were skipped.", LABELS[category], total, skipped)
        logger.info("%s: %d judgments.", LABELS[category], len(parsed))
        records.extend(parsed)
        groups[LABELS[category]] = len(parsed)

    # The same PDF listed twice (e.g. a joint judgment) is sent once.
    return merge_benches(records), groups


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Import Federal Shariat Court judgments (criminal, Shariat petitions, suo motu).")
    parser.add_argument("--dry-run", action="store_true", help="Test run: counts and what would be imported (storage/dry-run-results.json); nothing is sent.")
    parser.add_argument("--output", type=Path, default=None, help="With --dry-run: save the results to this JSON file instead.")
    parser.add_argument("--category", choices=[*SOURCES, "all"], default="all", help="Which list to read (default: all three).")
    parser.add_argument("--limit", type=int, default=None, help="Only process the first N new judgments (oldest first).")
    parser.add_argument("--resend", action="store_true", help="Send every judgment found again (fills empty fields on the site).")
    parser.add_argument("--skip-pdf", action="store_true", help="Do not read PDFs (no cited case law or PDF decision date).")
    parser.add_argument("--skip-summary", action="store_true", help="Do not write AI summaries.")
    parser.add_argument("--no-store-pdf", action="store_true", help="Do not download and store the PDF on the site (on by default).")
    parser.add_argument("--no-index-text", action="store_true", help="Do not extract and send full text + keywords (on by default).")
    parser.add_argument("--index-only", action="store_true", help="Only add text + keywords (and the stored PDF) for judgments already on the site.")
    parser.add_argument("--reindex-scanned", action="store_true", help="OCR again the judgments whose text on the site is partial / empty. Needs tesseract.")
    parser.add_argument("--verbose", action="store_true")
    args = parser.parse_args(argv)

    load_dotenv(BASE_DIR / ".env")
    configure_logging(STORAGE, args.verbose)
    settings = Settings.from_env(default_timeout=120, default_user_agent=BROWSER_AGENT)
    categories = list(SOURCES) if args.category == "all" else [args.category]

    with single_instance_lock(STORAGE) as acquired:
        if not acquired:
            logger.warning("Another scraper instance is already running; this run will exit.")
            return 0
        try:
            pipeline = Pipeline(settings, STORAGE, read_pdfs=not args.skip_pdf, summaries=not args.skip_summary, index_text=not args.no_index_text, store_pdf=not args.no_store_pdf)
            records, groups = collect(build_session(settings), settings, categories)
            if not records:
                logger.error("No judgments parsed; the FSC site may have changed or be unavailable.")
                return 1
            return pipeline.run(records, groups=groups, dry_run=args.dry_run, limit=args.limit, resend=args.resend, output=args.output, index_only=args.index_only, reindex_scanned=args.reindex_scanned)
        except Exception:
            logger.exception("Unhandled scraper error.")
            return 1


if __name__ == "__main__":
    raise SystemExit(main())
