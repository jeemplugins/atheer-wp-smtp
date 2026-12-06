# UX Audit: Atheer SMTP admin screens

**Perspective**: UX Engineer
**Date**: 2026-12-06
**Plan**: the plugin's admin screens as of 1.0.0 (`includes/admin/*`, `assets/`)

## Plan Summary
Site owners set up a mailer through a 3-step wizard or one settings page, send test
emails, read the email log and check their domain's DNS. This audit walks those
journeys as a first-time user and as a returning one.

## User Journey Map
1. Activate the plugin → notice on Plugins screen links to the wizard. OK
2. Open Settings > Atheer SMTP directly → lands on the long Settings form, not the wizard. FAIL
3. Wizard step 1: choose a mailer from cards. OK
4. Wizard step 2: enter details. WARN: no "step 2 of 3" in the page heading; secrets can't be checked for typos.
5. Wizard step 3: send a test → button gives no feedback while the SMTP server is contacted (can take 30s); double clicks send twice. FAIL
6. Test fails → raw error only, no guidance on what usually causes it. WARN
7. Test succeeds → "You are all set" and one button; backup mailer, alerts and domain check are not mentioned. WARN
8. Returning user opens Settings → no sign whether email is working, or of recent failures. FAIL
9. Settings is one long form with 6 to 8 sections and the Save button at the very end. WARN: easy to lose changes by switching tabs.
10. Email log → empty state says only "No emails logged yet." WARN; deleting one entry asks no confirmation. FAIL
11. Domain check → each record is explained well, but there is no overall verdict. WARN

## Verdict: APPROVE WITH CHANGES

## Critical Issues (Must Fix)
| # | Issue | Step in Journey | Impact on User | Fix |
|---|-------|----------------|----------------|-----|
| 1 | No status anywhere on the page | 8 | User can't tell if email works without sending a test | Header status pill plus overview tiles: mailer state, missing settings, last 7 days sent/failed |
| 2 | First visit opens the long settings form | 2 | New users face 30+ fields | Open the wizard by default until a mailer is chosen |
| 3 | No feedback while a test email sends | 5 | Users click again, sending duplicates | "Sending…" busy state and double-submit guard on test, alert and resend forms |
| 4 | Deleting a log entry has no confirmation | 10 | Irreversible loss on a misclick | Confirm on single and bulk delete |

## Recommendations
| # | Issue | Impact | Fix |
|---|-------|--------|-----|
| 1 | Long settings form, Save only at the bottom | Changes lost on tab switch | Section cards, sticky section links, sticky save bar with "unsaved changes" note and leave-page warning |
| 2 | Failed test gives raw error only | Users don't know what to try | "Things to check" list: credentials, verified sender, port/encryption pairing |
| 3 | Success screen ends the journey | Backup, alerts and DNS go unnoticed | Next-step cards: domain check, alerts, backup mailer |
| 4 | Secret fields can't be checked | Typos in API keys | Show/Hide toggle for what was typed (saved secrets are never sent to the page) |
| 5 | Wizard step headings | Screen reader and orientation | "Step N of 3: …" heading, "Done:" prefix for completed steps |
| 6 | Saved notice is a dead end | Users don't verify | "Send a test email to check them" link in the notice |
| 7 | Domain check lacks a verdict | Hard to scan | Summary line with counts |
| 8 | Empty log state | Unclear what will appear | Explain what is logged, link to a test; separate "no matches" message for filters |

## Nice-to-Haves
| # | Suggestion | Rationale |
|---|------------|-----------|
| 1 | Provider logos on mailer cards | Faster recognition; needs licence-safe artwork |
| 2 | Inline "Test connection" per provider | Avoids a page round trip |
| 3 | Dashboard widget with the 7-day stats | Visibility without opening the page |

## Interaction Consistency Check
Uses WordPress patterns throughout: nav tabs, form-table, list table, notices, standard
buttons. New elements (cards, tiles, save bar) follow postbox styling and keep
WordPress's buttons and focus styles; brand blue and cyan appear only in the header,
selected states and accents.

## Verdict Details
- Discoverability: CONCERNS (fixed: wizard default, overview links)
- Flow Completeness: CONCERNS (fixed: next steps after success)
- Error Recovery: CONCERNS (fixed: failure guidance, confirmations)
- Feedback & Status: CONCERNS (fixed: status, busy states, unsaved note)
- Consistency: PASS
