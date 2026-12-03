"""Shared pipeline for the judgment scrapers (identical copy in every judgements-scrapers/<court>-scraper).

Each scraper collects JudgmentRecords from its court's website; this module then:
  1. keeps only judgments not yet sent to the site (storage/state.json, see import_state.py),
  2. orders them oldest decision first, so the newest judgments are added to the site last,
  3. reads each PDF once in memory for the case law it cites (cached) and, when an
     ANTHROPIC_API_KEY is set, writes an AI summary (judgment_summary.py, cached),
  4. in a dry run prints the full counts and what would be imported, saving every field to JSON;
     otherwise POSTs each judgment to the Laravel /api/judgments/import endpoint, uploads the PDF
     file (/pdf) and its page text + keywords (/text),
  5. backfills: asks the site which of this court's judgments still lack the PDF link, the stored
     file or the text (/incomplete) and fills them in, so every run repairs earlier gaps.
"""

from __future__ import annotations

import fcntl
import io
import json
import logging
import os
import re
import sys
import time
import unicodedata
from contextlib import contextmanager
from dataclasses import asdict, dataclass, replace
from datetime import date
from logging.handlers import RotatingFileHandler
from pathlib import Path
from typing import Callable, Iterator

import requests
from pypdf import PdfReader
from requests.adapters import HTTPAdapter
from urllib3.util.retry import Retry

import text_indexer
from import_state import ImportState
from judgment_summary import Summarizer

logger = logging.getLogger("scraper")

MAX_PDF_BYTES = 25 * 1024 * 1024
MAX_PDF_PAGES = 80
MAX_CITED = 150
# Seconds between imports, to stay under the site's rate limit (600 a minute).
IMPORT_DELAY = float(os.getenv("IMPORT_DELAY", "0.15"))
# Court answers that mean "this server is refused" (IP / country / bot block, overload), not "this PDF is bad".
BLOCKED_STATUSES = frozenset({401, 403, 407, 429, 451, 500, 502, 503, 504})
# This many refused downloads in a row stop the run instead of trying thousands more.
MAX_BLOCKED_IN_A_ROW = 5
# Characters the site's URL validation (Laravel `url`) refuses; courts use some in file names, e.g. "...[UrduVersion].pdf".
_URL_ESCAPES = {" ": "%20", "[": "%5B", "]": "%5D", "{": "%7B", "}": "%7D", "|": "%7C", "^": "%5E", "`": "%60", '"': "%22", "<": "%3C", ">": "%3E", "\\": "%5C"}


def safe_url(url: str) -> str:
    """Percent-encode what the site would reject; the court serves the same file either way. Idempotent."""
    url = re.sub(r"%(?![0-9A-Fa-f]{2})", "%25", url.strip())

    return "".join(_URL_ESCAPES.get(ch, ch) for ch in url)


class CourtBlocked(RuntimeError):
    """The court site keeps refusing this server's downloads."""


@dataclass(frozen=True)
class Settings:
    import_url: str
    import_token: str
    timeout: tuple[float, float]  # (connect, read) for requests: a blocked court fails in seconds, a slow PDF still gets time
    max_retries: int
    delay: float
    user_agent: str

    @classmethod
    def from_env(cls, default_timeout: float = 60, default_user_agent: str = "Mozilla/5.0 (compatible; DaBarristerJudgments/1.0)") -> "Settings":
        return cls(
            import_url=os.getenv("JUDGMENTS_IMPORT_URL", "").strip(),
            import_token=os.getenv("JUDGMENTS_IMPORT_TOKEN", "").strip(),
            timeout=(min(float(os.getenv("CONNECT_TIMEOUT", "20")), read := float(os.getenv("REQUEST_TIMEOUT", str(default_timeout)))), read),
            max_retries=max(1, int(os.getenv("MAX_RETRIES", "3"))),
            delay=max(0.0, float(os.getenv("REQUEST_DELAY", "1.0"))),
            user_agent=os.getenv("USER_AGENT", default_user_agent).strip(),
        )


@dataclass(frozen=True)
class JudgmentRecord:
    court: str
    case_type: str
    case_number: str
    title: str
    judges: str
    decision_date: str | None
    pdf_path: str
    source_url: str
    slug: str
    bench: bool = False
    apex_court_case: str | None = None
    apex_court_status: str | None = None
    citation: str | None = None
    other_citation: str | None = None
    sc_citation: str | None = None
    tag_line: str | None = None
    remarks: str | None = None
    uploaded_on: str = ""
    is_published: bool = True
    is_reported: bool = True
    cited_citations: tuple[str, ...] = ()
    summary: dict | None = None

    def __post_init__(self) -> None:
        if self.pdf_path:
            object.__setattr__(self, "pdf_path", safe_url(self.pdf_path))

    def as_payload(self) -> dict[str, object]:
        payload = asdict(self)
        payload["cited_citations"] = list(self.cited_citations)
        payload["uploaded_on"] = self.uploaded_on or date.today().isoformat()  # the day the scraper ran

        return payload


# --- Infrastructure ----------------------------------------------------------


def configure_logging(storage: Path, verbose: bool = False) -> None:
    storage.mkdir(parents=True, exist_ok=True)
    root = logging.getLogger()
    root.setLevel(logging.DEBUG if verbose else logging.INFO)
    root.handlers.clear()
    formatter = logging.Formatter("%(asctime)s %(levelname)-8s %(message)s", datefmt="%Y-%m-%d %H:%M:%S")
    file_handler = RotatingFileHandler(storage / "scraper.log", maxBytes=5 * 1024 * 1024, backupCount=5, encoding="utf-8")
    file_handler.setFormatter(formatter)
    console = logging.StreamHandler(sys.stdout)
    console.setFormatter(formatter)
    root.addHandler(file_handler)
    root.addHandler(console)
    for noisy in ("httpx", "httpcore", "urllib3", "pypdf"):
        logging.getLogger(noisy).setLevel(logging.WARNING)


@contextmanager
def single_instance_lock(storage: Path) -> Iterator[bool]:
    """Prevent overlapping cron runs with a non-blocking advisory lock."""
    storage.mkdir(parents=True, exist_ok=True)
    handle = (storage / "scraper.lock").open("w", encoding="utf-8")
    try:
        try:
            fcntl.flock(handle.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            yield False
            return
        handle.write(str(os.getpid()))
        handle.flush()
        yield True
    finally:
        handle.close()


def build_session(settings: Settings, accept: str = "text/html,application/xhtml+xml,*/*;q=0.8") -> requests.Session:
    session = requests.Session()
    session.headers.update({"User-Agent": settings.user_agent, "Accept": accept, "Accept-Language": "en-US,en;q=0.9"})
    retry = Retry(
        total=settings.max_retries, connect=settings.max_retries, read=settings.max_retries, status=settings.max_retries,
        backoff_factor=2, status_forcelist=(429, 500, 502, 503, 504), allowed_methods=frozenset({"GET", "POST"}), raise_on_status=False,
    )
    adapter = HTTPAdapter(max_retries=retry)
    session.mount("https://", adapter)
    session.mount("http://", adapter)

    return session


def clean_text(value: str | None) -> str:
    return re.sub(r"\s+", " ", value or "").strip()


# Placeholder values courts put in an empty field; these must be stored as NULL, not as text.
PLACEHOLDERS = {"", "nil", "n/a", "na", "n.a", "n.a.", "-", "--", "---", "null", "none", "awaited", "not available", "not reported", "not applicable", "not yet", "citation awaited", "awaited citation"}


def clean_optional(value: str | None) -> str | None:
    """Cleaned text, or None when the value is empty or a placeholder ('Nil', 'N/A', 'awaited', ...)."""
    text = clean_text(value)

    return None if text.lower().strip(" .") in PLACEHOLDERS else text


def slugify(value: str) -> str:
    value = unicodedata.normalize("NFKD", value).encode("ascii", "ignore").decode()
    value = re.sub(r"[^\w\s-]", "", value).strip().lower()
    return re.sub(r"[-\s]+", "-", value).strip("-")


def parse_date(value: str | None) -> str | None:
    """dd-mm-yyyy (or with / or .) to yyyy-mm-dd."""
    match = re.search(r"(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})", value or "")
    if not match:
        return None
    day, month, year = (int(part) for part in match.groups())
    try:
        return date(year, month, day).isoformat()
    except ValueError:
        return None


MONTHS = {m: i for i, m in enumerate(["jan", "feb", "mar", "apr", "may", "jun", "jul", "aug", "sep", "oct", "nov", "dec"], start=1)}
DECISION_LABEL = re.compile(r"date\s+of\s+(?:the\s+)?(?:decision|judg(?:e)?ment|announcement)\s*[:.\-]*\s*(.{0,40})", flags=re.IGNORECASE)
DAY_MONTH_YEAR = re.compile(r"(\d{1,2})(?:st|nd|rd|th)?\s*(?:of\s+)?([a-z]{3,9})\.?,?\s*(\d{4})", flags=re.IGNORECASE)
MONTH_DAY_YEAR = re.compile(r"([a-z]{3,9})\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s*(\d{4})", flags=re.IGNORECASE)


def decision_date_from_text(text: str) -> str | None:
    """The date printed after "Date of Decision:" (or "Date of Judgment/Announcement") in a judgment.

    Handles 10.04.2025, 10-04-2025, 10/4/2025, 10th April, 2025, 10 Apr 2025 and April 10, 2025."""
    for match in DECISION_LABEL.finditer(text or ""):
        tail = match.group(1)
        found = parse_date(tail)
        if found:
            return found
        named = DAY_MONTH_YEAR.search(tail)
        parts = (named.group(1), named.group(2), named.group(3)) if named else None
        if parts is None and (named := MONTH_DAY_YEAR.search(tail)):
            parts = (named.group(2), named.group(1), named.group(3))
        if parts and (month := MONTHS.get(parts[1][:3].lower())):
            try:
                return date(int(parts[2]), month, int(parts[0])).isoformat()
            except ValueError:
                continue
    return None


def merge_benches(records: list[JudgmentRecord]) -> list[JudgmentRecord]:
    """One record per PDF; a judgment found under several judges (a bench) lists all of them."""
    merged: dict[str, JudgmentRecord] = {}
    for record in records:
        existing = merged.get(record.pdf_path)
        if existing is None:
            merged[record.pdf_path] = record
            continue
        names = [n for n in existing.judges.split(", ") if n]
        for name in record.judges.split(", "):
            if name and name not in names:
                names.append(name)
        merged[record.pdf_path] = replace(existing, judges=", ".join(names)[:500])

    return list(merged.values())


# --- Citations ----------------------------------------------------------------

PLD_COURTS = {
    "supremecourt": "SC", "sc": "SC",
    "lahore": "Lahore", "lah": "Lahore",
    "karachi": "Karachi", "kar": "Karachi", "sindh": "Sindh",
    "peshawar": "Peshawar", "pesh": "Peshawar",
    "quetta": "Quetta", "balochistan": "Balochistan", "bal": "Balochistan",
    "islamabad": "Islamabad", "isl": "Islamabad",
    "federalshariatcourt": "FSC", "fsc": "FSC",
    "ajk": "AJ&K", "aj&k": "AJ&K", "azadj&k": "AJ&K",
    "gb": "GB", "gilgitbaltistan": "GB",
}

YEAR_FIRST_REPORTERS = {
    "scmr": "SCMR", "clc": "CLC", "ylr": "YLR", "mld": "MLD", "cld": "CLD", "ptd": "PTD",
    "plc": "PLC", "plc(cs)": "PLC (C.S.)", "pcrlj": "PCr.LJ", "nlr": "NLR", "ptcl": "PTCL",
    "klr": "KLR", "gblr": "GBLR", "lhc": "LHC", "scp": "SCP", "ihc": "IHC",
    "phc": "PHC", "shc": "SHC", "bhc": "BHC",
}

PLD_PATTERN = re.compile(
    r"\bP\s*L\s*D\s+((?:19|20)\d{2})\s+"
    r"(Supreme\s+Court|Federal\s+Shariat\s+Court|Gilgit[-\s]*Baltistan|Azad\s+J\s*&\s*K|AJ\s*&\s*K|"
    r"Lahore|Lah|Karachi|Kar|Sindh|Peshawar|Pesh|Quetta|Balochistan|Bal|Islamabad|Isl|FSC|SC|GB)"
    r"\.?\s+(\d{1,5})\b",
    flags=re.IGNORECASE,
)

# PHC listings also write "2019 PLD Pesh. 12" (year first).
PLD_YEAR_FIRST_PATTERN = re.compile(
    r"\b((?:19|20)\d{2})\s+P\s*L\s*D\s+"
    r"(Supreme\s+Court|Federal\s+Shariat\s+Court|Lahore|Lah|Karachi|Kar|Sindh|Peshawar|Pesh|Quetta|Balochistan|Bal|Islamabad|Isl|FSC|SC)"
    r"\.?\s+(\d{1,5})\b",
    flags=re.IGNORECASE,
)

YEAR_FIRST_PATTERN = re.compile(
    r"\b((?:19|20)\d{2})\s+"
    r"(SCMR|CLC|YLR|MLD|CLD|PTD|PLC\s*\(\s*C\s*\.?\s*S\s*\.?\s*\)|PLC\s+CS|PLC|P\s*\.?\s*Cr\s*\.?\s*L\s*\.?\s*J|PCrLJ|"
    r"NLR|PTCL|KLR|GBLR|LHC|SCP|IHC|PHC|SHC|BHC)"
    r"\.?\s+(?:Note\s+)?(\d{1,6})\b",
)


def _key(value: str) -> str:
    return re.sub(r"[\s.]+", "", value).lower()


def _identity(case_number: str | None, title: str | None) -> tuple[str, str]:
    """Court-independent identity of a judgment, as the site's ReportedJudgment::normalizeKey() builds it."""
    return re.sub(r"[^a-z0-9]+", "", (case_number or "").lower()), re.sub(r"[^a-z0-9]+", "", (title or "").lower())


def extract_citations(text: str) -> list[str]:
    """Every distinct law report citation in ``text``, in order of appearance."""
    text = clean_text(text)
    found: list[tuple[int, str]] = []

    for pattern in (PLD_PATTERN, PLD_YEAR_FIRST_PATTERN):
        for match in pattern.finditer(text):
            year, court, page = match.groups()
            court_name = PLD_COURTS.get(_key(court).replace("-", ""), court.title())
            found.append((match.start(), f"PLD {year} {court_name} {int(page)}"))

    for match in YEAR_FIRST_PATTERN.finditer(text):
        year, reporter, page = match.groups()
        name = YEAR_FIRST_REPORTERS.get(_key(reporter).replace("plccs", "plc(cs)"))
        if name:
            found.append((match.start(), f"{year} {name} {int(page)}"))

    seen: set[str] = set()
    citations: list[str] = []
    for _, citation in sorted(found):
        if _key(citation) not in seen:
            seen.add(_key(citation))
            citations.append(citation)

    return citations


def read_pdf_text(content: bytes) -> str:
    reader = PdfReader(io.BytesIO(content))

    return "\n".join((page.extract_text() or "") for page in reader.pages[:MAX_PDF_PAGES])


def download_pdf(session: requests.Session, settings: Settings, url: str) -> bytes:
    """Download a court PDF into memory; refuse anything that is not a PDF or is too large."""
    with session.get(url, timeout=settings.timeout, stream=True) as response:
        response.raise_for_status()
        chunks: list[bytes] = []
        size = 0
        for chunk in response.iter_content(chunk_size=65536):
            size += len(chunk)
            if size > MAX_PDF_BYTES:
                raise ValueError(f"PDF larger than {MAX_PDF_BYTES // (1024 * 1024)} MB")
            chunks.append(chunk)

    content = b"".join(chunks)
    if not content.startswith(b"%PDF"):
        raise ValueError("response is not a PDF")

    return content


class JsonCache:
    def __init__(self, path: Path) -> None:
        self.path = path
        try:
            data = json.loads(path.read_text(encoding="utf-8"))
            self.data: dict[str, dict] = data if isinstance(data, dict) else {}
        except (OSError, ValueError):
            self.data = {}

    def save(self) -> None:
        self.path.parent.mkdir(parents=True, exist_ok=True)
        temporary = self.path.with_suffix(".tmp")
        temporary.write_text(json.dumps(self.data, ensure_ascii=False, indent=0), encoding="utf-8")
        temporary.replace(self.path)


# --- The pipeline -------------------------------------------------------------


class Pipeline:
    """Shared steps after a scraper has collected its records."""

    def __init__(self, settings: Settings, storage: Path, *, read_pdfs: bool = True, summaries: bool = True, index_text: bool = False, store_pdf: bool = False, refine: Callable[[JudgmentRecord, str], JudgmentRecord] | None = None) -> None:
        self.settings = settings
        # Optional court-specific fix-up from the PDF text (e.g. FCC: party names from the first page).
        self.refine = refine
        self.storage = storage
        self.read_pdfs = read_pdfs
        self.session = build_session(settings, accept="application/pdf,*/*;q=0.8")
        self.state = ImportState(storage / "state.json")
        self.citations = JsonCache(storage / "pdf_citations.json")
        self.summarizer = Summarizer(storage / "summaries.json", enabled=summaries)
        self.index_text = index_text
        self.store_pdf = store_pdf
        self.store_active = False  # set true only for a real import run (never a dry run)
        # The text and pdf endpoints sit beside the import endpoint (/api/judgments/import -> /text, /pdf).
        self.text_url = re.sub(r"/import/?$", "/text", settings.import_url) if settings.import_url else ""
        self.pdf_url = re.sub(r"/import/?$", "/pdf", settings.import_url) if settings.import_url else ""
        self.text_results: dict[str, text_indexer.TextResult] = {}
        self.pdf_bytes: dict[str, bytes] = {}  # transient: the downloaded file awaiting upload
        self.blocked_in_a_row = 0

    def pending(self, records: list[JudgmentRecord], resend: bool = False) -> list[JudgmentRecord]:
        """Judgments the site does not have yet, oldest decision first (today's go in last)."""
        todo = records if resend else [r for r in records if not self.state.is_imported(r.pdf_path)]

        return sorted(todo, key=lambda r: (r.decision_date or "0000-00-00", r.case_number))

    def text_done(self, pdf_url: str) -> bool:
        """Text already sent — unless it was a scanned PDF waiting for OCR and OCR is now installed."""
        if pdf_url in self.state.needs_ocr and text_indexer.ocr_available():
            return False
        return self.state.is_indexed(pdf_url)

    def enrich(self, record: JudgmentRecord) -> JudgmentRecord:
        """Cited case law (remarks/tag line + PDF) and the AI summary; each PDF is read at most once per run."""
        own = {_key(c) for c in (record.citation, record.other_citation, record.sc_citation) if c}
        cited = extract_citations(" ".join(filter(None, [record.tag_line, record.remarks])))
        cached = self.citations.data.get(record.pdf_path)
        summary = self.summarizer.cached(record.pdf_path)
        wants_index = self.index_text and record.pdf_path not in self.text_results and not self.text_done(record.pdf_path)
        wants_store = self.store_active and record.pdf_path not in self.pdf_bytes and not self.state.is_stored(record.pdf_path)
        needs_text = (self.read_pdfs and cached is None) or (self.summarizer.enabled and summary is None) or wants_index or wants_store

        text = ""
        if needs_text:
            time.sleep(self.settings.delay)
            content = b""
            try:
                content = download_pdf(self.session, self.settings, record.pdf_path)
                text = read_pdf_text(content)
            except Exception as exc:  # noqa: BLE001 - one unreadable PDF must not stop the run
                logger.warning("Could not read PDF %s: %s", record.pdf_path, exc)
                status = getattr(getattr(exc, "response", None), "status_code", None)
                if status in BLOCKED_STATUSES or isinstance(exc, (requests.ConnectionError, requests.Timeout)):
                    # The court refused this server, not this file: retry it next run, and stop if it keeps happening.
                    self.blocked_in_a_row += 1
                    if self.blocked_in_a_row >= MAX_BLOCKED_IN_A_ROW:
                        raise CourtBlocked(f"HTTP {status}" if status else type(exc).__name__) from exc
                elif not content and (wants_index or wants_store):
                    self.state.mark_unreadable(record.pdf_path)
            else:
                self.blocked_in_a_row = 0
            if cached is None and text:
                cached = {"cited": extract_citations(text)}
                self.citations.data[record.pdf_path] = cached
            # Full page-by-page text + keywords for phrase/keyword search, from the same download.
            if content and wants_index:
                self.text_results[record.pdf_path] = text_indexer.extract(content)
            # Keep the raw bytes to upload the file itself (so the site serves and can gate the PDF).
            if content and wants_store:
                self.pdf_bytes[record.pdf_path] = content

        cited += [str(c) for c in (cached or {}).get("cited") or []]
        unique: list[str] = []
        for citation in cited:
            if _key(citation) not in own and _key(citation) not in {_key(u) for u in unique}:
                unique.append(citation)

        if summary is None and self.summarizer.enabled:
            source = text or " ".join(filter(None, [record.tag_line, record.remarks]))
            summary = self.summarizer.summarize(record.pdf_path, source, {
                "Court": record.court, "Case": f"{record.case_type} {record.case_number}", "Title": record.title,
                "Bench": record.judges, "Decision date": record.decision_date, "Citation": record.citation or record.sc_citation,
                "Tag line": record.tag_line, "Remarks (court headnote)": record.remarks,
            })

        # Courts that list no decision date (or a wrong one) print it in the judgment: "Date of Decision: …".
        decided = record.decision_date or decision_date_from_text(text[:20000])

        enriched = replace(record, cited_citations=tuple(unique[:MAX_CITED]), summary=summary, decision_date=decided)

        return self.refine(enriched, text) if self.refine and text else enriched

    def save_caches(self) -> None:
        self.citations.save()
        self.summarizer.save()
        self.state.save()

    def send_text(self, record: JudgmentRecord) -> None:
        """POST a judgment's extracted page text + keywords to the site's /text endpoint (idempotent)."""
        result = self.text_results.get(record.pdf_path)
        if result is not None and result.status == "needs_ocr":
            # Remember it so this PDF is not downloaded again every run, and is retried once OCR exists.
            self.state.needs_ocr.add(record.pdf_path)
            self.state.mark_indexed(record.pdf_path)
        elif result is not None:
            self.state.needs_ocr.discard(record.pdf_path)
        if result is not None and not result.pages:
            # No readable text at all (empty or broken PDF): try again in a week, not on every run.
            self.state.mark_unreadable(record.pdf_path)
        if result is None or not result.pages or not self.text_url:
            return

        payload = {
            "pdf_path": record.pdf_path,
            # Identity fields so the site can match even if the court's PDF link changed since import.
            "court": record.court, "case_number": record.case_number, "title": record.title,
            "ocr_used": result.ocr_used,
            "status": result.status,
            "pages": [{"page": number, "body": body} for number, body in result.pages],
            "keywords": [{"keyword": keyword[:190], "frequency": frequency} for keyword, frequency in result.keywords],
        }
        headers = {"Authorization": f"Bearer {self.settings.import_token}", "Accept": "application/json"}
        try:
            response = self.session.post(self.text_url, json=payload, headers=headers, timeout=120)
        except requests.RequestException as exc:
            logger.warning("Text index POST failed for %s: %s", record.case_number, exc)
            return

        if response.status_code == 200:
            self.state.mark_indexed(record.pdf_path)
            self.state.clear_unreadable(record.pdf_path)
            body = response.json() if response.headers.get("content-type", "").startswith("application/json") else {}
            logger.info("    Indexed text: %s pages, %s keywords%s.", body.get("pages", "?"), body.get("keywords", "?"), " (OCR)" if result.ocr_used else (" (scanned — waiting for OCR)" if result.status == "needs_ocr" else ""))
        elif response.status_code == 404:
            logger.warning("Text index: no judgment yet for %s (metadata import must land first).", record.case_number)
        else:
            logger.warning("Text index failed for %s: HTTP %s %s", record.case_number, response.status_code, response.text[:200])

    def send_pdf(self, record: JudgmentRecord) -> None:
        """Upload the downloaded PDF file to the site so it stores and serves it itself."""
        content = self.pdf_bytes.pop(record.pdf_path, None)
        if content is None or not self.pdf_url:
            return

        headers = {"Authorization": f"Bearer {self.settings.import_token}", "Accept": "application/json"}
        files = {"pdf": ("judgment.pdf", content, "application/pdf")}
        # Identity fields so the site can match even if the court's PDF link changed since import.
        data = {"pdf_path": record.pdf_path, "court": record.court, "case_number": record.case_number, "title": record.title}
        try:
            response = self.session.post(self.pdf_url, data=data, files=files, headers=headers, timeout=120)
        except requests.RequestException as exc:
            logger.warning("PDF upload failed for %s: %s", record.case_number, exc)
            return

        if response.status_code == 200:
            self.state.mark_stored(record.pdf_path)
            body = response.json() if response.headers.get("content-type", "").startswith("application/json") else {}
            logger.info("    Stored PDF: %s KB.", round(int(body.get("bytes", len(content))) / 1024))
        elif response.status_code == 404:
            logger.warning("PDF upload: no judgment yet for %s (metadata import must land first).", record.case_number)
        else:
            logger.warning("PDF upload failed for %s: HTTP %s %s", record.case_number, response.status_code, response.text[:200])

    def post(self, payload: dict[str, object]) -> tuple[str, str | None]:
        """POST one judgment. Returns ("imported"|"duplicate"|"failed", error)."""
        headers = {"Authorization": f"Bearer {self.settings.import_token}", "Accept": "application/json"}
        last_error = "unknown error"

        for attempt in range(1, self.settings.max_retries + 1):
            try:
                response = self.session.post(self.settings.import_url, json=payload, headers=headers, timeout=60)
                if response.status_code in {200, 201}:
                    try:
                        status = response.json().get("status", "imported" if response.status_code == 201 else "duplicate")
                    except ValueError:
                        return "failed", f"HTTP {response.status_code} but the response was not JSON: {response.text[:200]}"
                    return (status, None) if status in {"imported", "duplicate"} else ("failed", f"unexpected API status {status!r}")
                if response.status_code == 429:
                    wait = min(int(response.headers.get("Retry-After") or 30), 120)
                    logger.warning("The site asked to slow down (429); waiting %ds.", wait)
                    time.sleep(wait)
                    last_error = "HTTP 429 Too Many Requests"
                    continue
                message = f"HTTP {response.status_code}: {response.text[:300]}"
                if response.status_code < 500:
                    return "failed", message
                last_error = message
            except requests.RequestException as exc:
                last_error = f"{type(exc).__name__}: {exc}"

            if attempt < self.settings.max_retries:
                time.sleep(min(2**attempt, 8))

        return "failed", last_error

    def scanned_on_site(self, court: str) -> set[str] | None:
        """PDF links of this court's judgments whose text on the site is partial / empty / waiting for OCR."""
        if not self.text_url:
            return None
        url = self.text_url.rsplit("/", 1)[0] + "/needs-text"
        try:
            response = self.session.get(url, params={"court": court.lower()}, headers={"Authorization": f"Bearer {self.settings.import_token}", "Accept": "application/json"}, timeout=120)
            response.raise_for_status()
        except requests.RequestException as exc:
            logger.error("Could not fetch the list of judgments that need text: %s", exc)
            return None
        return {path for row in response.json().get("judgments", []) for path in (row.get("pdf_path"), row.get("source_pdf_url")) if path}

    def incomplete_on_site(self, court: str) -> list[dict] | None:
        """This court's judgments on the site that lack the PDF link, the stored file or the text."""
        if not self.settings.import_url or not self.settings.import_token:
            return None
        url = re.sub(r"/import/?$", "/incomplete", self.settings.import_url)
        try:
            response = self.session.get(url, params={"court": court.lower()}, headers={"Authorization": f"Bearer {self.settings.import_token}", "Accept": "application/json"}, timeout=120)
        except requests.RequestException as exc:
            logger.warning("Backfill skipped: could not ask the site which judgments are incomplete: %s", exc)
            return None
        if response.status_code == 401:
            logger.error("Backfill skipped: the site rejected JUDGMENTS_IMPORT_TOKEN (HTTP 401).")
            return None
        if response.status_code != 200:
            logger.warning("Backfill skipped: %s answered HTTP %s (deploy the site first?).", url, response.status_code)
            return None
        try:
            return list(response.json().get("judgments", []))
        except ValueError:
            logger.warning("Backfill skipped: the site's answer was not JSON.")
            return None

    def backfill(self, found: list[JudgmentRecord], *, dry_run: bool = False, limit: int | None = None) -> int:
        """Fill in what earlier runs missed, for judgments ALREADY on the site: the court's PDF link
        (pdf_path), the stored PDF file (stored_pdf_path) and the page text + keywords. The site says
        what is missing (GET /api/judgments/incomplete), so this works even without storage/state.json
        and for judgments imported by an older scraper or by hand. PDFs that failed in the last week are
        left for later. Runs automatically after every import run (and after --index-only)."""
        if not found or not (self.store_pdf or self.index_text):
            return 0
        court = found[0].court
        rows = self.incomplete_on_site(court)
        if rows is None:
            return 1 if not dry_run else 0

        by_pdf = {r.pdf_path: r for r in found}
        by_identity: dict[tuple[str, str], JudgmentRecord] = {}
        for r in found:
            by_identity.setdefault(_identity(r.case_number, r.title), r)

        relink: list[JudgmentRecord] = []
        todo: list[JudgmentRecord] = []
        counts = {"link": 0, "file": 0, "text": 0, "later": 0, "unknown": 0}
        for row in rows:
            record = by_pdf.get(row.get("pdf_path") or "") or by_pdf.get(row.get("source_pdf_url") or "") or by_identity.get(_identity(row.get("case_number"), row.get("title")))
            if record is None:
                # Not in this run's listing (older import, a different page): use the site's own PDF link.
                url = row.get("pdf_path") or row.get("source_pdf_url")
                if not url:
                    counts["unknown"] += 1
                    continue
                record = JudgmentRecord(court=court, case_type="", case_number=str(row.get("case_number") or ""), title=str(row.get("title") or ""), judges="", decision_date=row.get("decision_date"), pdf_path=url, source_url="", slug="")
            elif row.get("needs_pdf_link"):
                relink.append(record)
                counts["link"] += 1

            needs_file = bool(row.get("needs_file")) and self.store_pdf
            needs_text = bool(row.get("needs_text")) and self.index_text
            if not (needs_file or needs_text):
                continue
            if self.state.recently_unreadable(record.pdf_path):
                counts["later"] += 1
                continue
            counts["file"] += int(needs_file)
            counts["text"] += int(needs_text)
            if not dry_run:
                # The site is the truth: resend only what it lacks (and nothing it already has).
                (self.state.stored.discard if needs_file else self.state.mark_stored)(record.pdf_path)
                (self.state.indexed.discard if needs_text else self.state.mark_indexed)(record.pdf_path)
            todo.append(record)

        logger.info(
            "Backfill: %d %s judgments on the site are incomplete; missing PDF link: %d, stored PDF: %d, text: %d; failed in the last week (later): %d; no PDF link anywhere: %d.",
            len(rows), court, counts["link"], counts["file"], counts["text"], counts["later"], counts["unknown"],
        )
        if limit:
            todo = todo[:limit]
        if dry_run:
            if todo or relink:
                logger.info("Dry run: a real run would now fill in %d judgments (and re-send the PDF link of %d).", len(todo), len(relink))
            return 0
        if not todo and not relink:
            return 0

        for record in relink:
            status, error = self.post(record.as_payload())
            if status == "failed":
                logger.warning("PDF link backfill failed for %s: %s", record.case_number, error)
            else:
                self.state.mark(record.pdf_path)
            time.sleep(IMPORT_DELAY)

        return self.index_existing(todo, limit=None, resend=False)

    def index_existing(self, found: list[JudgmentRecord], *, limit: int | None, resend: bool, force: set[str] | None = None) -> int:
        """Backfill text + keywords (and the stored PDF) for judgments ALREADY on the site, without
        re-importing their metadata. Matches by PDF URL on the /text and /pdf endpoints, so it never
        touches columns the site already has — ideal for LHC/PHC whose metadata was imported earlier."""
        self.store_active = self.store_pdf
        self.summarizer.enabled = False  # no summaries here; this pass only adds text, keywords and the file
        if not self.text_url and not self.pdf_url:
            logger.error("JUDGMENTS_IMPORT_URL must be set (the /text and /pdf endpoints derive from it).")
            return 1

        todo = [
            r for r in found
            if (force is not None and r.pdf_path in force)
            or (force is None and ((self.index_text and (resend or not self.text_done(r.pdf_path))) or (self.store_pdf and (resend or not self.state.is_stored(r.pdf_path)))))
        ]
        if force is not None:
            # Re-extract the text of these even though they were indexed before (scanned PDFs → OCR).
            for r in todo:
                self.state.indexed.discard(r.pdf_path)
        todo = sorted(todo, key=lambda r: (r.decision_date or "0000-00-00", r.case_number))
        if resend:
            self.state.indexed.clear()
            self.state.stored.clear()
        if limit:
            todo = todo[:limit]
        logger.info("Index-only: %d of %d judgments need text%s.", len(todo), len(found), " and/or the stored PDF" if self.store_pdf else "")

        for index, record in enumerate(todo, start=1):
            record = self.enrich(record)
            if self.store_active:
                self.send_pdf(record)
            if self.index_text:
                self.send_text(record)
            logger.info("[%d/%d] %s %s", index, len(todo), record.case_type, record.case_number)
            if index % 25 == 0:
                self.save_caches()
            time.sleep(IMPORT_DELAY)

        self.save_caches()
        logger.info("Index-only complete: processed %d.", len(todo))

        return 0

    def run(self, found: list[JudgmentRecord], **options) -> int:
        """Run the import; stop cleanly (state saved) if the court keeps refusing PDF downloads."""
        try:
            return self._run(found, **options)
        except CourtBlocked as exc:
            self.save_caches()
            logger.error(
                "Stopped: the court site refused %d PDF downloads in a row (%s). It is blocking this server, usually its IP or "
                "country (court sites often refuse foreign / data-centre IPs). Nothing was marked unreadable. Run from a "
                "Pakistani connection, or set HTTPS_PROXY in this .env to a Pakistani proxy, then run again.",
                MAX_BLOCKED_IN_A_ROW, exc,
            )
            return 1

    def _run(self, found: list[JudgmentRecord], *, groups: dict[str, int], dry_run: bool, limit: int | None, resend: bool, output: Path | None, index_only: bool = False, reindex_scanned: bool = False) -> int:
        """Counts, new judgments only, oldest first, enrich, then dry run report or import."""
        if reindex_scanned:
            if not text_indexer.ocr_available():
                logger.error("--reindex-scanned needs Tesseract OCR (apt install tesseract-ocr / brew install tesseract).")
                return 1
            court = found[0].court if found else ""
            force = self.scanned_on_site(court)
            if force is None:
                return 1
            logger.info("The site lists %d %s judgments with partial / empty text.", len(force), court)
            return self.index_existing(found, limit=limit, resend=False, force=force)
        if index_only:
            code = self.index_existing(found, limit=limit, resend=resend)
            return max(code, self.backfill(found, limit=limit))
        self.store_active = self.store_pdf and not dry_run  # a dry run never uploads files
        new = self.pending(found, resend)
        logger.info(
            "Found %d judgments in total; already on the site: %d; to %s now: %d.",
            len(found), len(found) - len(new) if not resend else 0, "check" if dry_run else "import", len(new),
        )
        if limit:
            new = new[:limit]
            logger.info("Limited to the first %d (oldest first).", limit)
        if self.summarizer.enabled:
            logger.info("AI summaries on (model %s, effort %s).", self.summarizer.model, self.summarizer.effort)
        elif not os.getenv("ANTHROPIC_API_KEY"):
            logger.info("AI summaries off: set ANTHROPIC_API_KEY in .env to turn them on.")
        if self.index_text:
            logger.info("PDF text indexing on (phrase/keyword search)%s.", "" if text_indexer.ocr_available() else "; OCR unavailable (install tesseract for scanned judgments)")
        if self.store_pdf:
            logger.info("PDF storing on: the file is downloaded and uploaded to the site%s.", "" if not dry_run else " (skipped in a dry run)")

        if dry_run:
            enriched = []
            for index, record in enumerate(new, start=1):
                enriched.append(self.enrich(record))
                if index % 25 == 0:
                    self.citations.save()
                    self.summarizer.save()
            self.citations.save()
            self.summarizer.save()
            report_dry_run(found, enriched, groups, self.state, output or self.storage / "dry-run-results.json", self.text_results)
            self.backfill(found, dry_run=True, limit=limit)
            return 0

        if not self.settings.import_url or not self.settings.import_token:
            logger.error("JUDGMENTS_IMPORT_URL and JUDGMENTS_IMPORT_TOKEN must be set to import.")
            return 1

        counts = {"imported": 0, "duplicate": 0, "failed": 0}
        for index, record in enumerate(new, start=1):
            record = self.enrich(record)
            if index > 1:
                time.sleep(IMPORT_DELAY)
            status, error = self.post(record.as_payload())
            counts[status] += 1
            if status == "failed" and (error or "").startswith("HTTP 401"):
                logger.error(
                    "The site rejected JUDGMENTS_IMPORT_TOKEN (HTTP 401): nothing can be imported, stored or indexed. "
                    "Make the token in this .env equal JUDGMENTS_IMPORT_TOKEN in the site's .env (docs/judgment-automation.md)."
                )
                self.save_caches()
                return 1
            if status == "failed":
                logger.error("[%d/%d] Failed: %s %s -> %s", index, len(new), record.case_type, record.case_number, error)
            else:
                self.state.mark(record.pdf_path)
                logger.info("[%d/%d] %s: %s %s (%s)", index, len(new), status.capitalize(), record.case_type, record.case_number, record.decision_date or "no date")
                if self.store_active:
                    self.send_pdf(record)
                if self.index_text:
                    self.send_text(record)
            if index % 25 == 0:
                self.save_caches()

        self.save_caches()
        logger.info("Completed. Imported=%d Already there=%d Failed=%d.", counts["imported"], counts["duplicate"], counts["failed"])

        # Judgments already on the site that still lack the PDF link, the stored file or the text.
        self.backfill(found, limit=limit)

        # Scanned PDFs that were waiting for OCR: index them now that Tesseract is available.
        waiting = [r for r in found if r.pdf_path in self.state.needs_ocr]
        if waiting and self.index_text and text_indexer.ocr_available():
            logger.info("OCR is available: indexing %d scanned judgments that were waiting for it.", len(waiting))
            self.index_existing(waiting, limit=None, resend=False)
        elif waiting:
            logger.warning("%d scanned judgments are waiting for OCR; install tesseract-ocr to index their text.", len(waiting))

        return 1 if counts["failed"] else 0


def report_dry_run(found: list[JudgmentRecord], shown: list[JudgmentRecord], groups: dict[str, int], state: ImportState, target: Path, text_results: dict[str, "text_indexer.TextResult"] | None = None) -> None:
    """Full counts first, then each judgment that would be imported, and all fields saved to JSON."""
    print(f"\n=== {len(found)} judgments found; {sum(1 for r in found if state.is_imported(r.pdf_path))} already imported; {len(found) - sum(1 for r in found if state.is_imported(r.pdf_path))} new ===")
    if groups:
        print("By judge / source:")
        for name, count in sorted(groups.items(), key=lambda item: (-item[1], item[0])):
            print(f"  {count:>5}  {name}")

    for index, record in enumerate(shown or [], start=1):
        print(f"\n[{index}] {record.case_type} | {record.case_number}   [{'reported' if record.is_reported else 'unreported'}]")
        print(f"    Title:      {record.title}")
        print(f"    Bench:      {record.judges}  [{'D.B.' if record.bench else 'S.B.'}]")
        if record.apex_court_case or record.apex_court_status:
            print(f"    Apex court: {record.apex_court_case or '-'}  ({record.apex_court_status or '-'})")
        print(f"    Citation:   {record.citation or '-'}   Other: {record.other_citation or '-'}   SC: {record.sc_citation or '-'}")
        print(f"    Decided:    {record.decision_date or '-'}   Uploaded (run date): {record.as_payload()['uploaded_on']}")
        print(f"    PDF:        {record.pdf_path}")
        if record.tag_line:
            print(f"    Tag line:   {record.tag_line[:240]}")
        if record.remarks:
            remarks = record.remarks.replace("\n", " ")
            print(f"    Remarks:    {remarks[:240]}{'…' if len(remarks) > 240 else ''}")
        print(f"    Cites:      {', '.join(record.cited_citations) or '-'}")
        result = (text_results or {}).get(record.pdf_path)
        if result is not None:
            print(f"    Text:       {result.page_count} pages ({result.status}{', OCR' if result.ocr_used else ''}); keywords: {', '.join(k for k, _ in result.keywords[:12]) or '-'}")
        if record.summary:
            print(f"    Summary:    {record.summary.get('overview', '')[:300]}")
            print(f"    Outcome:    {record.summary.get('outcome', '')}")

    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps([r.as_payload() for r in shown or []], ensure_ascii=False, indent=2), encoding="utf-8")
    logger.info("Dry run: %d shown; full data saved to %s. Nothing was imported.", len(shown or []), target)
