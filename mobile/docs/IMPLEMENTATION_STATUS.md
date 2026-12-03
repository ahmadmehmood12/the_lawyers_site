# Implementation Status

Updated: 2026-12-03

The app is wired to the real Laravel REST API (`/api/v1`, Sanctum). Mock data and demo login are removed.

| Area | Status | Screens (src/screens) | API |
|---|---|---|---|
| Launch | Done | `bootstrap/SplashScreen` (animated, brand green, auto-advance, maintenance/force-update), `bootstrap/OnboardingScreen` | `GET /app/config` |
| Auth | Done | `auth/{Login,TwoFactor,Register,ForgotPassword(+ResetCode, NewPassword),VerifyEmail,BiometricUnlock}` | `auth/*` |
| Client | Done | `client/{ClientHome,FindLawyers,LawyerProfile,FirmProfile,BookAppointment,ClientAppointments,ClientCases,ClientCaseDetail,Invoices(+Favourites)}` | `home`, `lawyers*`, `firms*`, `client/*` |
| Lawyer / firm | Done (read + appointments) | `workspace/{WorkspaceHome,WorkspaceCases,WorkspaceCaseDetail,CourtDiary,WorkspaceAppointments,Availability,Clients(+ClientDetail),Team}` | `workspace/*` |
| Account | Done | `account/{Account,ProfileForms(EditProfile, ChangePassword),TwoFactorSetup,NotificationsScreens(Notifications, NotificationPrefs)}` | `account/*`, `notifications/*` |
| Push | Done (needs a dev/prod build) | `src/lib/push.ts` registers after sign-in; tap opens Notifications | `account/device-token` |

Navigation: `RootNavigator` → splash/onboarding → auth stack → verify email → biometric lock → `ClientTabs` (Home, Find, Appointments, Cases, Profile) or `LawyerTabs` (Home, Cases, Diary — Team for firms, Appointments with request badge, More).

## Added 2026-11-24 (all through the web-bridge API = the web's own actions)
| Area | Screens |
|---|---|
| Cases / clients | `workspace/CaseFormScreen` (new/edit), `ClientFormScreen` (new/edit), case file: Edit, hearings (schedule, reschedule, cancel, outcome via `HearingFormScreen`), tasks, documents |
| Tasks | `workspace/TasksScreen` (+ `TaskSheet`, `TaskRow`) |
| Documents | `workspace/DocumentsScreen` (lawyers: vault, filters, upload, open; clients: shared docs + upload) |
| Drafting | `workspace/DraftsScreen` (list, new from template), `DraftEditorScreen` (WebView rich text, save, review/approve, PDF/Word export) |
| Messages | `account/MessagesScreens` (inbox, new conversation, thread with attachments, 8 s refresh) — lawyers and clients |
| Invoices | `workspace/InvoiceScreens` (list + totals, new invoice with items, detail: issue, void, record payment (idempotency key), PDF, receipts); clients: invoice detail + PDF + receipts |
| AI | `workspace/AiScreen` |
| Judgments | `shared/JudgmentScreens` (search with excerpts, court/judge/bench/pair/citation filters; detail, PDF view, plan-gated download) |
| Navigation | bottom bar — lawyer/firm: Home · Cases · Diary · Messages · More; client: Home · Find · Appointments · Messages · More. `account/MoreScreen` = tile grid of every other module (permission-aware, badges) + Account |
| Shared kit | `components/Form.tsx` (Picker, DateField, TimeField, SwitchRow, useForm, FormScreen), `api/web.ts` (webPage/webPost/webPut, formData uploads, openFile download+share, uuid) |
New dependencies: expo-document-picker, expo-sharing, react-native-webview.

## Added 2026-12-03: Legal Tools (web bridge, same actions as the web)
| Area | Screens |
|---|---|
| Legal Tools | `workspace/LegalToolsScreens` — `LegalToolsHomeScreen` (search across tools/terms/sections/guides, category lists, recently used, guides, recent terms), `LegalToolScreen` (form rendered from the server's field schema: money/number/counter/select/chips/toggle/date/repeater, server calculation, result, Save / Update saved / Save as new, PDF + print via share sheet), `LegalCalculationsScreen` (own saved calculations, tool filter, search, load more), `LegalCalculationScreen` (rename, edit inputs, recalculate, duplicate, view PDF, share/print, delete) |
| Reference | `workspace/LegalLibraryScreens` — dictionary (category, letter, EN/UR search), term, library (section-number search, statutes, guides), act, section (EN + Urdu explanation, verified case law, related, prev/next), practice guide (English / اردو) |
| Shared | `lib/legalTools.ts` (types, `formatValue`, `isVisible` = server rule, `filteredOptions`, Feather icon per tool), `screens/workspace/LegalToolForm.tsx` (`ToolForm`, `ToolResultView`), `api/web.ts` `postFile()` (POST → file → share sheet) |
| Entry points | More tile "Legal Tools" and Home "Legal tools" shortcuts, both only with org permission `legal_tools.use` |
No new dependencies.

## Checks
`npm run typecheck` clean; `npx expo export --platform android` bundles (2026-11-24, again 2026-12-03 with Legal Tools). No automated test suite.

## Form fixes (2026-12-03)
- Dropdowns with ≤ 6 options opened empty (advocate category, task assignee / priority / status, client message language, tehsil / city): fixed in `Picker`.
- Real pickers for every date (calendar), time and year field; no typed `YYYY-MM-DD` / `HH:MM` left (hearings, tasks, invoices, case, profile, judgment filters, availability).
- Task: Reporter field (web TaskDialog). Case form: all web fields (judge by court, courtroom, jurisdiction, province/district/tehsil, FIR date, bail status, investigation notes, parties, case team + lead, fee, fee arrangement, strategy notes; share with client on by default). Hearing: judge list for the court, case court as default. Register: Bar Council dropdown.
- Checks: `npm run typecheck`, `npx expo export --platform android`.
