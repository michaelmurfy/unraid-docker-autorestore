#!/usr/bin/env python3
"""Build a self-contained, locally installable Unraid .plg file."""

from base64 import b64encode
from pathlib import Path

NAME = "container-recovery"
VERSION = "1.1.1"
ROOT = Path(__file__).parent
SOURCE = ROOT / "source"
OUTPUT = ROOT / f"{NAME}-{VERSION}.plg"

files = {
    f"/usr/local/emhttp/plugins/{NAME}/ContainerRecovery.page": SOURCE / "ContainerRecovery.page",
    f"/usr/local/emhttp/plugins/{NAME}/actions.php": SOURCE / "actions.php",
    f"/usr/local/emhttp/plugins/{NAME}/scripts/check-and-restore": SOURCE / "scripts" / "check-and-restore",
    f"/usr/local/emhttp/plugins/{NAME}/scripts/install-cron": SOURCE / "scripts" / "install-cron",
}

installer = [
    "set -e",
    f"mkdir -p /usr/local/emhttp/plugins/{NAME}/scripts",
]
for destination, source in files.items():
    payload = b64encode(source.read_bytes()).decode()
    installer.extend(
        [
            f"base64 -d > {destination!r} <<'PAYLOAD'",
            payload,
            "PAYLOAD",
        ]
    )
installer.extend(
    [
        f"chmod 0755 /usr/local/emhttp/plugins/{NAME}/scripts/*",
        f"mkdir -p /boot/config/plugins/{NAME}",
        f"if [ ! -f /boot/config/plugins/{NAME}/settings.json ]; then",
        f"  cat > /boot/config/plugins/{NAME}/settings.json <<'SETTINGS'",
        '{"enabled": true, "schedule": "45 2 * * *", "containers": ["sonarr"]}',
        "SETTINGS",
        "fi",
        f"bash /usr/local/emhttp/plugins/{NAME}/scripts/install-cron",
        "",
    ]
)

content = f"""<?xml version="1.0" standalone="yes"?>
<!DOCTYPE PLUGIN [
<!ENTITY name "{NAME}">
<!ENTITY version "{VERSION}">
]>
<PLUGIN name="&name;" author="Local" version="&version;" launch="Utilities/ContainerRecovery" min="7.0.0" icon="medkit">
<CHANGES>
###&version;
- Added Utilities menu placement, protected-container selector, and safe missing-template discovery.
</CHANGES>
<FILE Run="/bin/bash">
<INLINE><![CDATA[
{chr(10).join(installer)}
]]></INLINE>
</FILE>
<FILE Run="/bin/bash" Method="remove">
<INLINE><![CDATA[
rm -f /etc/cron.d/container-recovery
sed -i '/^# container-recovery begin$/,/^# container-recovery end$/d' /etc/cron.d/root
killall -HUP crond 2>/dev/null || true
rm -rf /usr/local/emhttp/plugins/container-recovery
rm -rf /boot/config/plugins/container-recovery
]]></INLINE>
</FILE>
</PLUGIN>
"""
OUTPUT.write_text(content)
print(OUTPUT)
