<?php
declare(strict_types=1);

const SETTINGS = '/boot/config/plugins/container-recovery/settings.json';
const CRON_INSTALLER = '/usr/local/emhttp/plugins/container-recovery/scripts/install-cron';
const WORKER = '/usr/local/emhttp/plugins/container-recovery/scripts/check-and-restore';

header('Content-Type: application/json');

function respond(array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function settings(): array {
    $defaults = [
        'enabled' => true,
        'schedule' => '45 2 * * *',
        'containers' => ['sonarr'],
    ];
    $saved = json_decode((string) @file_get_contents(SETTINGS), true);
    return is_array($saved) ? array_merge($defaults, $saved) : $defaults;
}

function normaliseContainers(string $text): array {
    $items = preg_split('/[\s,]+/', trim($text)) ?: [];
    $items = array_values(array_unique(array_filter($items, static fn($name) =>
        preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/', $name) === 1
    )));
    sort($items, SORT_NATURAL | SORT_FLAG_CASE);
    return $items;
}

function normaliseContainerArray(array $items): array {
    $joined = [];
    foreach ($items as $item) {
        if (is_string($item)) {
            $joined[] = $item;
        }
    }
    return normaliseContainers(implode("\n", $joined));
}

function dockerContainerNames(): array {
    $output = [];
    exec("docker ps -a --format '{{.Names}}' 2>/dev/null", $output, $code);
    return $code === 0 ? normaliseContainerArray($output) : [];
}

function templateNames(): array {
    $names = [];
    foreach (glob('/boot/config/plugins/dockerMan/templates-user/my-*.xml') ?: [] as $template) {
        $xml = @simplexml_load_file($template);
        $name = $xml instanceof SimpleXMLElement ? trim((string) $xml->Name) : '';
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*$/', $name)) {
            $names[strtolower($name)] ??= $name;
        }
    }
    return normaliseContainerArray(array_values($names));
}

function missingTemplateNames(): array {
    $present = array_flip(array_map('strtolower', dockerContainerNames()));
    return array_values(array_filter(
        templateNames(),
        static fn(string $name): bool => !isset($present[strtolower($name)])
    ));
}

function save(array $settings): void {
    $dir = dirname(SETTINGS);
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
        throw new RuntimeException('Unable to create the plugin settings directory.');
    }
    $temp = SETTINGS . '.tmp';
    if (file_put_contents($temp, json_encode($settings, JSON_PRETTY_PRINT) . PHP_EOL, LOCK_EX) === false ||
        !rename($temp, SETTINGS)) {
        throw new RuntimeException('Unable to save plugin settings.');
    }
}

$action = $_POST['action'] ?? '';
try {
    if ($action === 'status') {
        respond(['ok' => true, 'settings' => settings(), 'containers' => dockerContainerNames()]);
    }

    if ($action === 'discover') {
        respond(['ok' => true, 'containers' => missingTemplateNames()]);
    }

    if ($action === 'save') {
        $schedule = trim((string) ($_POST['schedule'] ?? ''));
        if ($schedule !== '' && !preg_match('/^[0-9*\/,\ -]+\s+[0-9*\/,\ -]+\s+[0-9*\/,\ -]+\s+[0-9*\/,\ -]+\s+[0-9*\/,\ -]+$/', $schedule)) {
            respond(['ok' => false, 'error' => 'Use a five-field cron schedule containing only numbers, *, /, comma, hyphen, and spaces.'], 422);
        }
        $newSettings = [
            'enabled' => ($_POST['enabled'] ?? 'false') === 'true',
            'schedule' => $schedule,
            'containers' => normaliseContainerArray(array_merge(
                is_array($_POST['containers'] ?? null) ? $_POST['containers'] : [],
                normaliseContainers((string) ($_POST['missingContainers'] ?? ''))
            )),
        ];
        save($newSettings);
        exec('bash ' . escapeshellarg(CRON_INSTALLER) . ' 2>&1', $output, $code);
        if ($code !== 0) {
            respond(['ok' => false, 'error' => implode("\n", $output) ?: 'Could not install the cron schedule.'], 500);
        }
        respond(['ok' => true, 'settings' => $newSettings]);
    }

    if ($action === 'run') {
        exec('bash ' . escapeshellarg(WORKER) . ' --restore 2>&1', $output, $code);
        respond(['ok' => $code === 0, 'output' => implode("\n", $output), 'exitCode' => $code]);
    }

    if ($action === 'restoreSelected') {
        $selected = normaliseContainerArray(
            is_array($_POST['containers'] ?? null) ? $_POST['containers'] : []
        );
        if (!$selected) {
            respond(['ok' => false, 'error' => 'Select at least one discovered container to restore.'], 422);
        }
        $command = 'bash ' . escapeshellarg(WORKER) . ' --restore ' .
            implode(' ', array_map('escapeshellarg', $selected)) . ' 2>&1';
        exec($command, $output, $code);
        respond(['ok' => $code === 0, 'output' => implode("\n", $output), 'exitCode' => $code]);
    }
} catch (Throwable $error) {
    respond(['ok' => false, 'error' => $error->getMessage()], 500);
}

respond(['ok' => false, 'error' => 'Unknown action.'], 400);
