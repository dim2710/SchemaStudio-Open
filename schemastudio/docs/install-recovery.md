# Installation and recovery

Use the native MODX package manager on a disposable installation before upgrading any maintained site. Create a paired snapshot of the MODX database and component files, including file modes, the current package registry and package staging. Verify that the snapshot can be restored. Record the active versions, checksums, and counts of existing SchemaStudio configuration rows.

The PL13 preflight checks the installation paths and permissions, the database connection, and the staged file hashes before the package's first component vehicle. Post-copy validation checks the deployed file inventory before creating configuration tables or normalizing internal paths. The final package gate checks the expected configuration tables, settings, snippet, plugin and event binding before saving the menu entry. Existing settings values and configuration rows are preserved by the normal upgrade path.

Treat the operation as complete only after the native package registry confirms the intended version, the install log has no unresolved errors, and the installed files and configuration rows match the expected postconditions. A validator's success message alone is insufficient. MODX/xPDO and MySQL may persist individual file or database changes before a later step fails. A failed or interrupted installation does not automatically roll back.

After failure or interruption:

1. Keep the affected installation out of service. Preserve the installer log and current database and file evidence. Do not retry on ambiguous or partially changed state.
2. Restore the paired, verified database and filesystem snapshot, including the package registry and the original ownership and modes. Restore into an isolated verification instance first where feasible.
3. Check package registry, version, original payload hashes and modes, configuration counts and data fingerprints, public JSON-LD, and manager smoke tests before returning the restored instance to use.
4. Correct the prerequisite and repeat only from a confirmed baseline. On a disposable clean installation, a verified clean reprovision is an alternative to restoration.

## Legacy duplicate assets after upgrade

PL13 transports the public asset tree once. On an existing installation, the obsolete `core/components/schemastudio/_install` directory can remain in place. The installation does not remove it. Direct requests to the legacy connector remain denied by its SEC-R13 guard.

After successful upgrade and smoke tests, compare `_install/assets/components/schemastudio` with the PL12 legacy manifest in `_build/pl12-legacy-assets.sha256` from the source distribution. Check that the entire `_install` tree contains only those seven files, with no links, extra files or changed content. During a maintenance window, preserve that verified directory by moving it to the private backup location outside the web root. Leave unfamiliar content in place for review. Keep the saved tree with the paired database and filesystem recovery snapshot.
