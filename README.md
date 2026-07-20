# Unraid Docker AutoRestore

An Unraid plugin that restores missing Docker containers from their saved
Unraid user templates.

## Features

- A **Utilities → Container Recovery** page.
- A multi-select list of containers protected by scheduled recovery.
- An optional five-field cron schedule, defaulting to `45 2 * * *`.
- A manual recovery action for the protected list.
- A discovery view for missing template-backed containers, with explicit
  selection and confirmation before restoration.

## Safety

Scheduled recovery only considers the protected-container list. It never
modifies a Docker container that is currently present.

Discovery lists all saved templates whose container is absent. Since Unraid can
retain old templates, discovered containers are never restored automatically:
each must be explicitly selected and confirmed.

For every recovery, the plugin verifies that:

1. the container name is valid;
2. its `my-<container>.xml` user template exists; and
3. the template’s `<Name>` exactly matches the requested container.

## Build

Requires Python 3:

```bash
python3 build.py
```

This creates a locally installable `container-recovery-<version>.plg` file.

## Install

Copy the generated `.plg` file to the Unraid server, then install it:

```bash
scp container-recovery-<version>.plg root@YOUR_UNRAID_HOST:/tmp/
ssh root@YOUR_UNRAID_HOST 'plugin install /tmp/container-recovery-<version>.plg'
```

The default schedule runs 45 minutes after Community Applications Docker Auto
Update starts at 02:00. The plugin does not patch or depend on Community
Applications internals.
