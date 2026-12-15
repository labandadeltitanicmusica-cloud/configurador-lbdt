<?php
// Ejecutar únicamente desde PHP CLI mediante una tarea Cron de Hostinger.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/google.php';

date_default_timezone_set('UTC');
$pdo = db();
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$expiredCount = 0;
$followupCount = 0;

// Caduca los presupuestos enviados que han superado los 30 días.
$q = $pdo->query("SELECT id,quote_sent_at,quote_expires_at FROM requests
    WHERE status='Presupuesto enviado'
      AND quote_expires_at IS NOT NULL
      AND quote_expires_at<=UTC_TIMESTAMP()");
$expiredRows = $q->fetchAll();

foreach ($expiredRows as $item) {
    $id = (int)$item['id'];
    $u = $pdo->prepare("UPDATE requests
        SET status='Presupuesto caducado',last_action_by='system',last_action_at=UTC_TIMESTAMP()
        WHERE id=? AND status='Presupuesto enviado' AND quote_expires_at<=UTC_TIMESTAMP()");
    $u->execute([$id]);
    if ($u->rowCount() < 1) continue;

    $event = $pdo->prepare("INSERT INTO request_events
        (request_id,event_type,description,metadata_json,actor_email)
        VALUES(?,?,?,?,?)");
    $event->execute([
        $id,
        'budget_expired',
        'El presupuesto ha caducado al cumplirse 30 días desde su envío.',
        json_encode(['quote_sent_at'=>$item['quote_sent_at'],'quote_expires_at'=>$item['quote_expires_at']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        'Sistema'
    ]);
    $rowQ = $pdo->prepare('SELECT * FROM requests WHERE id=?');
    $rowQ->execute([$id]);
    $row = $rowQ->fetch();
    if ($row) {
        try { google_sync_request_workflow($row); }
        catch (Throwable $e) { error_log('Cron Sheets quote expiry request '.$id.': '.$e->getMessage()); }
    }
    $expiredCount++;
}

// Deja constancia una sola vez cuando se cumplen 90 días sin respuesta.
$q = $pdo->query("SELECT id,quote_sent_at,quote_followup_at FROM requests
    WHERE status='Presupuesto caducado'
      AND quote_followup_at IS NOT NULL
      AND quote_followup_at<=UTC_TIMESTAMP()
      AND quote_followup_notified_at IS NULL");
$followups = $q->fetchAll();
foreach ($followups as $item) {
    $id = (int)$item['id'];
    $u = $pdo->prepare("UPDATE requests SET quote_followup_notified_at=UTC_TIMESTAMP()
        WHERE id=? AND status='Presupuesto caducado' AND quote_followup_notified_at IS NULL
          AND quote_followup_at<=UTC_TIMESTAMP()");
    $u->execute([$id]);
    if ($u->rowCount() < 1) continue;
    $event = $pdo->prepare("INSERT INTO request_events
        (request_id,event_type,description,metadata_json,actor_email)
        VALUES(?,?,?,?,?)");
    $event->execute([
        $id,
        'budget_followup_due',
        'Han pasado 90 días desde el envío del presupuesto. Contactar de nuevo con la pareja.',
        json_encode(['quote_sent_at'=>$item['quote_sent_at'],'quote_followup_at'=>$item['quote_followup_at']],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        'Sistema'
    ]);
    $followupCount++;
}

echo 'Presupuestos caducados: '.$expiredCount.PHP_EOL;
echo 'Seguimientos a 90 días marcados: '.$followupCount.PHP_EOL;
