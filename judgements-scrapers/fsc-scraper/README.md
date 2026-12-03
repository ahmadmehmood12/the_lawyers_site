# FSC judgments scraper

Imports **Federal Shariat Court of Pakistan** judgments (`court = fsc`) from three lists on
https://www.federalshariatcourt.gov.pk, all read without a browser:

| List | Source |
|---|---|
| Criminal (`criminaljudgments.html`) | `POST judgments_api.php` with `category=criminal`: every row at once as JSON |
| Suo motu (`suomoto.html`) | the same API with `category=suomoto` |
| Shariat petitions (`shariatjudgment2.2.php`) | server-rendered table `#jdTable`; PDF at `?download=<id>` |

## Field mapping (`reported_judgments`, `court = fsc`)
| Court field | Stored as |
|---|---|
| Case No (`casejno` / Sh.P. No) | `case_number` as listed; `case_type` normalised (Criminal Appeal, Jail Criminal Appeal, Criminal Revision, Shariat Petition, Shariat Suo Motu, …) |
| Party names (`pn`) | `title`, "VERSUS" → "v." |
| Decided by (`decidedby`, one judge per line) / Author Judge | `judges`; two or more judges → `bench` = 1 (D.B.) |
| Judgment / Decision date (`31-3-2026`, `19 Mar 2025`) | `decision_date`; if missing, the "Date of Judgment/Decision" line in the PDF |
| Subject + Section(s) / Law challenged | `tag_line` |
| Remarks (Shariat petitions) | `remarks` |
| Citation (`PLD 1981 FSC115` → `PLD 1981 FSC 115`) | `citation` |
| Download link | `pdf_path`; the PDF is downloaded and **stored on the site** |
| — | `uploaded_on` = the day the scraper runs, `is_reported` = 1, `is_published` = 1, `source_url` = the list page |

From each PDF (one download): **cited citations**, **page-by-page text** and **keywords** (shared
`text_indexer.py`), and optionally an AI summary (`ANTHROPIC_API_KEY`). Checked 2026-12-03: 388 criminal,
163 Shariat petitions, 2 suo motu (547; 10 listed rows have no PDF). Many 1980s PDFs carry a poor embedded text
layer, so their keywords are noisy.

## Run
```bash
cd judgements-scrapers/fsc-scraper
python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
cp .env.example .env                                  # JUDGMENTS_IMPORT_URL + JUDGMENTS_IMPORT_TOKEN
.venv/bin/python scraper.py --dry-run --limit 5       # counts per list + the first 5 new, nothing sent
.venv/bin/python scraper.py                           # first run: everything, oldest first; later runs: only new
```
Every run also **backfills**: it asks the site (`GET /api/judgments/incomplete?court=fsc`) which FSC judgments
still lack the PDF link, the stored PDF or the text, and fills them in.

Options: `--category criminal|shariat|suomoto|all`, `--dry-run`, `--output FILE`, `--limit N`, `--resend`,
`--skip-pdf`, `--skip-summary`, `--no-store-pdf`, `--no-index-text`, `--index-only`, `--reindex-scanned`, `--verbose`.

Daily cron (server timezone Asia/Karachi):
```
45 3 * * * cd /www/wwwroot/thelawyer.duckdns.org/judgements-scrapers/fsc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
```
Full guide: `docs/judgment-automation.md`.
