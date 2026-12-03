# FCC judgments scraper

Imports **Federal Constitutional Court of Pakistan** judgments and orders from https://fccp.gov.pk/judgements
(`court = fcc`). The page is a React app; the scraper calls the court's public JSON API directly (no browser,
no captcha):

| Endpoint | Returns |
|---|---|
| `GET /api/public/site/publications/judgement?size=200[&cursor=…]` | judgments (cursor paging) |
| `GET /api/public/site/publications/order?size=200[&cursor=…]` | orders |
| `GET /api/public/site/files/<sha256>` | the PDF (the DOWNLOAD button) |

## Field mapping (`reported_judgments`, `court = fcc`)
| API / PDF | Stored as |
|---|---|
| `body.title` (`F.C.P.L.A. No. 2083 of 2026`) | `case_number`; `case_type` from it (`C.P.L.A.`, `F.C.P.L.A.`, `C.R.P.`, …; orders get " (Order)") |
| party names on the PDF's first page ("… Petitioner(s) Versus … Respondent(s)" or an "A v. B" caption) | `title` (falls back to the case number) |
| `body.authors` | `judges` (author judge) |
| judges under "Present:" / "Bench:" in the PDF | `bench` = 1 (D.B.) when two or more |
| "Announced in Open Court … on 17/11/2026" or the date under the signatures | `decision_date` (only between Oct 2025 and the upload date, PKT) |
| `body.tagline` | `tag_line` |
| `body.approvedForReporting` | `is_reported` |
| PDF URL | `pdf_path`; the PDF is downloaded and **stored on the site** |
| — | `uploaded_on` = the day the scraper runs, `is_published` = 1, `source_url` = the judgements page |

From each PDF (one download): party names, bench, decision date, **cited citations**, **page-by-page text** and
**keywords** (shared `text_indexer.py`), and optionally an AI summary (`ANTHROPIC_API_KEY`).
Checked 2026-12-03: 153 judgments + 33 orders; on 60 sampled PDFs parties 58/60, decision date 55/60.

## Run
```bash
cd judgements-scrapers/fcc-scraper
python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
cp .env.example .env                                  # JUDGMENTS_IMPORT_URL + JUDGMENTS_IMPORT_TOKEN
.venv/bin/python scraper.py --dry-run --limit 5       # counts + the first 5 new (with text), nothing sent
.venv/bin/python scraper.py                           # first run: everything, oldest first; later runs: only new
```
Every run also **backfills**: it asks the site (`GET /api/judgments/incomplete?court=fcc`) which FCC judgments
still lack the PDF link, the stored PDF or the text, and fills them in.

Options: `--kind judgement|order|all`, `--dry-run`, `--output FILE`, `--limit N`, `--resend`, `--skip-pdf`,
`--skip-summary`, `--no-store-pdf`, `--no-index-text`, `--index-only`, `--reindex-scanned`, `--verbose`.

Daily cron (server timezone Asia/Karachi):
```
30 3 * * * cd /www/wwwroot/thelawyer.duckdns.org/judgements-scrapers/fcc-scraper && .venv/bin/python scraper.py >> storage/cron.log 2>&1
```
Full guide: `docs/judgment-automation.md`.
