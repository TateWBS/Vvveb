# TateWBS CMS — development and release policy

This fork retains upstream Vvveb history and AGPLv3-or-later licensing. Upstream master is mirrored on master; feature PRs target development; stable receives only reviewed, tested release candidates.

## Verified starting point

Upstream tag 1.0.9.0 and the initial master/development/stable all point to 5d333228e0ef25db86a23f4130b00fbea6c7a716. The upstream source index.php uses a placeholder V_VERSION (0.0.7); the official deployable latest.zip identifies the release as 1.0.9.0. Do not deploy a GitHub source archive directly: it omits git submodule contents and may lack built assets.

Official reference package: https://github.com/givanz/Vvveb/releases/download/1.0.9.0/latest.zip
GitHub asset digest: sha256:4a8a0a8c534b59999250eb30d8a0a7f83dc16d01435fd3de20bfa2be31af6625

The source and previously supplied installation ZIP contain different blob hashes. Reconcile differences on a clean build before promoting any candidate. Do not assume the uploaded ZIP is byte-identical to the official asset.

## Phase 1 (draft)
- MariaDB migration helper: physical identifiers and configured prefix, retry-safe ADD, missing-table creation without installer DROP statements, preserve custom columns, fail on unexpected schema statements.
- Compare incoming and old schema before copying installer files for mysqli.
- Protect db.php and env.php in normal staged update copy/move paths; report failures as errors.
- Keep existing auth, REST, GraphQL, marketplaces and submodule pins intact.
- Branding is applied by a packaging overlay, not by replacing the admin-template gitlink.

## Release gates (not yet production ready)
1. Reconcile official source and packaged release, pin all submodules, build assets, stamp the version and apply branding.
2. Run PHP/JS syntax, schema parser and migration regressions, real MariaDB and MySQL migration tests, login, builder, marketplace and plugin smoke tests. Test partial-update recovery and prefixed databases.
3. Build full and update-only artifacts from a clean workspace; never package customer config, media, plugins or database dumps. Publish checksums and signed manifests. Protect stable and require reviewed PRs.
4. Implement and test a TateWBS-only core update channel with trusted manifest, signature and digest verification before extraction, explicit monotonic versions, backup/restore and safe retry. Until this exists the native core updater still uses the official Vvveb endpoint; it can overwrite local modifications.
5. Verify a staging copy of Fairview Inn from a consistent file/database backup before any live rollout. DDL may auto-commit. Rollback requires restoring both database and files.

Upstream synchronization: sync master, then merge master into development through a reviewed PR; resolve conflicts and retest. Never force-push development or stable to match upstream. Keep official marketplace updates separate from custom client themes and plugins.

## Primary hosting profile

See [IONOS Ultimate](ionos/README.md) for shared-hosting deployment gates, PHP settings and the read-only CLI preflight. Do not overwrite a live site's configuration.
