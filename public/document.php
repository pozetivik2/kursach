<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$user = require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
csrf_check();

$type = post_str('type');
if (!in_array($type, ['client_card', 'visits_certificate', 'hall_load_report'], true)) {
    flash_add('error', 'Неизвестный тип документа.');
    redirect('/documents.php');
}
$params = [
    'client_id' => (int) post_str('client_id'),
    'from' => post_str('from') ?: date('Y-m-01'),
    'to' => post_str('to') ?: date('Y-m-d'),
];
if ($type !== 'hall_load_report' && $params['client_id'] <= 0) {
    flash_add('error', 'Выберите клиента.');
    redirect('/documents.php');
}

try {
    $payload = document_payload($type, $params);
    $pdf = build_pdf($payload['lines']);
} catch (PDOException $e) {
    app_log_write('PDF SQL: ' . $e->getMessage());
    flash_add('error', 'Нет данных для документа: проверьте, что импортированы sql/schema_and_data.sql и sql/database_objects.sql.');
    redirect('/documents.php');
} catch (Throwable $e) {
    app_log_write('PDF: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    flash_add('error', $e->getMessage());
    redirect('/documents.php');
}

try {
    log_action('export', $type === 'hall_load_report' ? 'activities' : 'clients',
        $type === 'hall_load_report' ? null : $params['client_id'], null, ['document' => $type, 'format' => 'pdf']);
} catch (Throwable $e) {
    app_log_write('PDF log: ' . $e->getMessage());
}

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $payload['filename'] . '"');
header('Content-Length: ' . strlen($pdf));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
echo $pdf;
exit;