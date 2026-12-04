# Implementation Plan: Tiered Smart Assets Features

## Goal

Extend the existing Smart Assets application with tiered organization, sharing, reports, and storage limits. Continue using the current AI worker, supported media types, and processing pipeline. The existing `admin` role controls tier management and admin reporting; no developer-specific role is needed.

## Agreed tiers

| Feature | Tier 1 | Tier 2 | Tier 3 |
| --- | --- | --- | --- |
| Personal library, collections, notes, favorites, tags, and filters | Yes | Yes | Yes |
| Saved text-only searches and usage dashboard | Yes | Yes | Yes |
| Share assets with registered users | No | Yes | Yes |
| CSV and JSON reports, including shared assets | No | No | Yes |
| Storage limit (decimal bytes) | 1,000,000,000 | 5,000,000,000 | 10,000,000,000 |

Shares provide view-only access to metadata through a **Shared with me** tab. Recipients cannot download the original, edit, delete, or reshare assets. Shared storage counts against the owner only. Saved searches support the existing text-only mode and text queries, not query images.

On downgrade below Tier 2, revoke and delete all shares created by that owner in the same transaction as the tier change. Later upgrades do not restore shares. Preserve owned files on downgrade; block new uploads when the new quota would be exceeded.

## Phase 1: Tiers and storage accounting

1. Add a new numbered PostgreSQL migration: a constrained tier field on users with Tier 1 default; per-asset byte size and quota reservation state as needed; and tier change history with acting administrator and timestamp.
2. Add tier management to the current admin dashboard. Enforce the existing admin role and CSRF protection on the server.
3. Enforce storage quotas in bytes atomically, including simultaneous uploads. Reserve capacity before writing an object, and prevent an upload from exceeding the current tier limit.
4. Backfill sizes for existing assets from local or cloud storage. Until reconciled, treat their sizes as unknown rather than zero and do not claim quota usage is complete. Define a safe way to prevent quota bypass during reconciliation.
5. Release reservations for confirmed storage failures. Reconcile ambiguous outcomes before releasing capacity, and handle abandoned reservations. Record usage against the owner, not recipients.
6. Ensure tier changes and upload reservations synchronize so concurrent uploads and downgrades cannot bypass limits.

**Verify:** Defaults, authorized tier changes, exact boundaries, concurrent uploads, failures, abandoned reservations, existing-file reconciliation, and over-quota downgrades. Confirm the existing worker still processes supported uploads.

## Phase 2: Personal library and filtering

1. Add an owner-managed display name, notes, and favorite status. Renaming the display name must not change the underlying storage object.
2. Add collections and collection membership, and personal tags distinct from AI-generated tags.
3. Provide filters by file type, status, date, favorite, collection, and personal tag.
4. Enforce ownership in every read and mutation. Escape user-provided text on output.

**Verify:** Owners can organize their assets. Other users cannot read or alter private notes, tags, collections, or favorites by changing request IDs.

## Phase 3: Saved searches and usage dashboard

1. Save named text queries in text-only mode and re-run them through the current search endpoint. Do not persist query images.
2. Display storage used and allowance, upload counts, status breakdown, and file-type breakdown for each user.
3. Identify incomplete storage figures until all old asset sizes are reconciled.

**Verify:** Saved searches are private, use the existing authorization checks, and return the same results as equivalent manual text-only searches.

## Phase 4: View-only sharing

1. Add an asset shares table linking an asset, owner, and registered recipient. Prevent duplicates and self-sharing; enforce ownership and recipient validity on the server.
2. Allow Tier 2 and 3 owners to create and revoke shares. Add a Shared with me tab showing shared metadata and status.
3. Keep ownership and quota with the owner. Do not offer recipients original-file downloads, editing, deletion, or resharing. Ensure direct endpoints enforce the same restrictions.
4. When downgrading below Tier 2, delete all outgoing shares atomically with the tier change. Existing files remain owned by the user.
5. Define whether shared assets appear only in Shared with me or also in search; the tab is required, while search integration requires a deliberate authorization design.

**Verify:** Two-user isolation, authorized shared views, forbidden direct downloads and mutations, revocation, downgrade, re-upgrade, and concurrent share creation versus downgrade.

## Phase 5: Tier 3 reports

1. Provide CSV and JSON exports containing assets currently owned by or shared with the requesting Tier 3 user.
2. Include relevant metadata, AI descriptions, tags, summaries, and an owned/shared indicator. Avoid exposing storage URIs, credentials, or private owner notes to recipients.
3. Recheck role, tier, and current share authorization at export time. Handle spreadsheet formula injection in CSV fields.

**Verify:** Lower tiers cannot export; reports contain all and only authorized assets; revoked shares disappear; special characters and spreadsheet formulas are handled safely.

## Phase 6: Admin reporting and deployment

1. Extend the current admin dashboard with account counts, upload trends, processing failures, storage usage, and counts by tier. Restrict every report and tier-management operation to the existing admin role.
2. Add migrations, meaningful integration tests, and CI checks. Document local configuration, upgrade behavior, quota reconciliation, and cloud deployment.
3. Test the deployed flow using separate administrator, owner, and recipient accounts, including quota enforcement, tier changes, sharing, and exports.

## Implementation order

Start with Phase 1: quota accounting and tier enforcement underpin the remaining features. Implement the personal library and saved searches next, followed by sharing, exports, and admin reporting. Keep existing AI worker behavior unchanged throughout.
