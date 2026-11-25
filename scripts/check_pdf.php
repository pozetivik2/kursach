<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Скрипт выполняется только из командной строки: php scripts/check_pdf.php');
}

require dirname(__DIR__) . '/src/bootstrap.php';

$fail = 0;
$ok = static function (string $msg): void { echo "[ок]     " . $msg . "\n"; };
$bad = static function (string $msg) use (&$fail): void { $fail++; echo "[ошибка] " . $msg . "\n"; };

echo "Проверка формирования PDF\n\n";

foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) {
    extension_loaded($ext) ? $ok('расширение ' . $ext) : $bad('нет расширения ' . $ext);
}
function_exists('gzcompress') ? $ok('сжатие zlib') : $ok('zlib нет — шрифт будет встроен без сжатия');

$path = pdf_font_path();
if ($path === null) {
    $bad('файл шрифта не найден. Проверенные пути:');
    foreach (pdf_font_candidates() as $c) {
        echo "         - " . $c . "\n";
    }
    exit(1);
}
$ok('шрифт: ' . $path . ' (' . filesize($path) . ' байт)');

try {
    $font = new Ttf(pdf_font_bytes());
    $ok('разбор шрифта: глифов ' . $font->numGlyphs . ', unitsPerEm ' . $font->unitsPerEm);
    $gid = $font->gid(mb_ord('А', 'UTF-8'));
    $gid > 0 ? $ok('кириллица: глиф «А» = ' . $gid) : $bad('в шрифте нет кириллических глифов');
} catch (Throwable $e) {
    $bad('шрифт: ' . $e->getMessage());
    exit(1);
}

try {
    $codes = db()->query('SELECT code FROM doc_templates ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $codes ? $ok('шаблоны: ' . implode(', ', $codes)) : $bad('таблица doc_templates пуста');
    foreach (['client_card', 'visits_certificate', 'hall_load_report'] as $need) {
        in_array($need, $codes, true) ? $ok('шаблон ' . $need) : $bad('нет шаблона ' . $need);
    }
    $routines = db()->query(
        'SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()'
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach (['fn_subscription_state', 'fn_client_visits_count', 'sp_hall_load_report'] as $need) {
        in_array($need, $routines, true)
            ? $ok('объект БД ' . $need)
            : $bad('нет объекта ' . $need . ' — импортируйте sql/database_objects.sql');
    }
    $clientId = (int) db()->query('SELECT id FROM clients ORDER BY id LIMIT 1')->fetchColumn();
    $clientId > 0 ? $ok('клиент для проверки: id ' . $clientId) : $bad('в таблице clients нет записей');
} catch (Throwable $e) {
    $bad('база данных: ' . $e->getMessage());
    exit(1);
}

$params = ['client_id' => $clientId, 'from' => date('Y-m-01'), 'to' => date('Y-m-d')];
foreach (['client_card', 'visits_certificate', 'hall_load_report'] as $type) {
    try {
        $payload = document_payload($type, $params);
        $bytes = build_pdf($payload['lines']);
        $file = APP_ROOT . '/logs/pdf_' . $type . '.pdf';
        file_put_contents($file, $bytes);
        $ok($type . ': ' . strlen($bytes) . ' байт → ' . $file);
    } catch (Throwable $e) {
        $bad($type . ': ' . $e->getMessage());
    }
}

echo "\n" . ($fail === 0 ? 'Все проверки пройдены.' : 'Найдено проблем: ' . $fail) . "\n";
exit($fail === 0 ? 0 : 1);