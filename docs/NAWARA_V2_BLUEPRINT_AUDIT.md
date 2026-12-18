# NAWARA V2 — Blueprint & Security Audit

Audit snapshot: branch `feature/fondasi-akun-otorisasi`, CI workflow run #1063 (commit `dc61f4b8836d2072231caaff266eae7cf909c710`) completed successfully with 259 tests passed and 1,741 assertions. This document records the intended operational rules and the main implementation/test references; it is not a claim of external legal certification or production deployment.

## Roles, authorization, and privacy

| Role / rule | Implementation references | Feature coverage |
|---|---|---|
| Approved account and role authorization; Guru BK requires active staff profile | `EnsurePasswordChanged`, `EnsureUserHasRole`, `StaffProfile` | `EnsureUserHasRoleTest`, `AuthenticationTest`, `RoleDashboardAndProfileTest` |
| Admin may operate as substitute BK only when no approved active BK is available; role remains Admin and actions are audited | `StudentDisciplineController`, `FormalComplaintController`, `StoryConversationController` | `StudentDisciplineTest`, `FormalComplaintTest`, `StoryConversationTest` |
| Admin may monitor complaint records but cannot appoint/reappoint handlers or Anti-Bullying Team; Principal owns assignment and escalation access | `FormalComplaintController` | `FormalComplaintTest` |
| Principal sees escalated complaint cases only | `FormalComplaintController` | `FormalComplaintTest` |
| Student sees public status/summary, not internal case notes or evidence | `FormalComplaintController` | `FormalComplaintTest` |
| Anonymous Story identity remains private; only designated Admin may reveal it via controlled process, with reason/code checks and audit | `StoryConversationController`, `StoryIdentitySettingController`, `StoryIdentityDisclosureRequestController`, `StoryIdentityAccessLog` | `StoryConversationTest` |
| Team Anti-Bullying receives only assigned cases | `FormalComplaintController` and assignment models | `FormalComplaintTest` |
| Staff account and employment status changes are audited; open assignments block unsafe deactivation | `StaffAccountController`, `PersonnelController` | `AdminStaffAccountTest`, `PersonnelManagementTest` |

## Student lifecycle and discipline

- Student imports and approvals are covered by `StudentController`, `StudentRegistrationApprovalController`, and `StudentRegistrationApprovalTest`.
- Academic-year/class history and capacity rules are covered by `AcademicStructureController`, `StudentClassHistory`, and `AcademicStructureManagementTest` / `ClassCapacityTest`.
- Alumni records are retained rather than hard-deleted; access and retention behavior is covered by `AlumniRetentionTest`.
- Violation records use the central `ViolationCatalog`; pending verification adds no points, verified records count catalog points, unproven records do not count, student responses and reversals are recorded, and audit history is retained. See `StudentDisciplineController`, `ViolationCatalogController`, `StudentViolation`, `ViolationVerificationTest`.
- Point bands: green below 30; yellow 30–49; red 50 or above.
- Parent/guardian summons records include date, purpose, meeting outcome, follow-up, recorder, and audit trail. Each red-category student has an individual confidential PDF, including a summons section even when no summons is recorded. See `StudentParentSummons`, `StudentDisciplineController`, `StudentDisciplinePdfReport`, `StudentDisciplineTest`.
- Discipline detail and confidential red-category PDF are restricted to Admin/Guru BK; designated Admin Utama has monitoring access, and substitute Admin access follows active-counselor restrictions.

## Reports and digital approval

- Aggregate reports are PDF only; legacy export endpoint also returns PDF.
- Official aggregate report records capture filters, summary snapshot, issuer, issue timestamp, and a SHA-256 metadata fingerprint (64 lowercase hexadecimal characters).
- Guru BK approval precedes Principal approval. Each approval is tied to the same report hash and stores signer account, role, timestamp, IP, user-agent, and audit event.
- Official PDF displays digital approval status, signer names/roles and timestamps, and QR verification URL; no handwritten signature or uploaded signature image is used.
- QR points to public verification metadata only. Verification page does not expose student identity, complaint text, story content, evidence, or internal notes.
- Important limitation: current SHA-256 fingerprint is computed from the report snapshot/metadata, not from the downloaded PDF bytes. Verification checks the stored report record and approvals; it does not prove the downloaded PDF's byte-level integrity and is not a certified electronic signature (TTE).
- Renderer prefers the official NAWARA and school PNG logo assets, with JPEG fallback for hosts without GD, and uses navy/gold/ivory layout plus QR code. See `NawaraPdfReport`, `NawaraQrCode`, `ReportController`, `ReportApprovalController`, `OfficialReport`, `ReportApproval`, `ReportsAndNotificationsTest`, `ReportApprovalTest`.

## Current test gate

GitHub Actions test workflow #1063 on commit `dc61f4b8836d2072231caaff266eae7cf909c710` completed with **success**: 259 tests passed (1,741 assertions; 2 deprecated tests). Re-run CI after any further code or documentation changes. No merge to `main` or deployment is performed by this audit.
