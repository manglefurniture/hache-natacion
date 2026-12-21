<?php

declare(strict_types=1);

/**
 * Transporte transaccional compartido mediante la API HTTPS de Resend.
 *
 * Variables requeridas en producción:
 * HACHE_RESEND_API_KEY
 * HACHE_EMAIL_FROM
 *
 * Opcional:
 * HACHE_EMAIL_FROM_NAME (Hache Natación)
 *
 * HACHE_ALERT_EMAIL_TO se usa únicamente para alertas operativas internas.
 */
function hache_email_config(): array
{
    return [
        'api_key'=>trim((string)(getenv('HACHE_RESEND_API_KEY')?:'')),
        'from'=>trim((string)(getenv('HACHE_EMAIL_FROM')?:'')),
        'from_name'=>trim((string)(getenv('HACHE_EMAIL_FROM_NAME')?:'Hache Natación')),
    ];
}

function hache_enviar_correo_transaccional(string $to,string $subject,string $body,?string $idempotencyKey=null): bool
{
    $to=trim($to);
    $cfg=hache_email_config();
    if($to===''||$cfg['api_key']===''||$cfg['from']===''){
        error_log('[notificaciones-email] Configuración Resend incompleta; correo omitido.');
        return false;
    }
    if(!filter_var($to,FILTER_VALIDATE_EMAIL)||!filter_var($cfg['from'],FILTER_VALIDATE_EMAIL)){
        error_log('[notificaciones-email] Dirección de correo inválida; correo omitido.');
        return false;
    }
    try{
        return hache_resend_send($cfg['api_key'],$cfg['from'],$cfg['from_name'],$to,$subject,$body,$idempotencyKey);
    }catch(Throwable $e){
        error_log('[notificaciones-email] No se pudo enviar correo transaccional: '.$e->getMessage());
        return false;
    }
}

function hache_construir_alerta_nueva_inscripcion(array $alumno,string $tipoIngreso,array $detalle=[]):array
{
    $nombre = trim((string)($alumno['nombre'] ?? 'Alumno'));
    $sede = trim((string)($alumno['sede_nombre'] ?? $alumno['sede_clave'] ?? ''));
    $whatsapp = trim((string)($alumno['whatsapp'] ?? ''));
    $correo = trim((string)($alumno['correo'] ?? ''));
    $fechaInicio = trim((string)($alumno['fecha_inicio'] ?? ''));
    $plan = trim((string)($alumno['plan_nombre'] ?? ''));
    $esIntensivo=strtoupper($tipoIngreso)==='INTENSIVO';
    $tipo = $esIntensivo ? 'Curso intensivo' : 'Clases regulares';
    $horario = trim((string)($detalle['horario'] ?? ''));
    $cursoInicio = $esIntensivo ? trim((string)($detalle['curso_inicio'] ?? '')) : '';

    $subject = 'Nueva inscripción · ' . $tipo . ($sede !== '' ? ' · ' . $sede : '');
    $lines = [
        'Nueva inscripción en Hache Natación',
        '',
        'Alumno: ' . $nombre,
        'Modalidad: ' . $tipo,
        'Sede: ' . ($sede !== '' ? $sede : '—'),
        'WhatsApp: ' . ($whatsapp !== '' ? $whatsapp : '—'),
        'Correo: ' . ($correo !== '' ? $correo : '—'),
        (!$esIntensivo&&!empty($detalle['fecha_inicio_preferida'])?'Fecha de inicio preferida (por confirmar): ':'Fecha de inicio: ') . ($fechaInicio !== '' ? $fechaInicio : '—'),
    ];
    if ($plan !== '') $lines[] = 'Plan: ' . $plan;
    if ($horario !== '') $lines[] = 'Horario: ' . $horario;
    $planClasesSemana = (int)($detalle['plan_clases_semana'] ?? 0);
    if (!$esIntensivo && in_array($planClasesSemana,[3,5],true)) $lines[] = 'Plan elegido: ' . $planClasesSemana . ' clases por semana';
    if ($cursoInicio !== '') $lines[] = 'Inicio del intensivo: ' . $cursoInicio;
    $lines[] = '';
    $lines[] = 'Estado administrativo: ' . (string)($alumno['estado_administrativo'] ?? 'PENDIENTE');
    $body = implode("\r\n", $lines);

    return ['subject'=>$subject,'body'=>$body];
}

function hache_notificar_nueva_inscripcion_whatsapp(array $alumno,array $detalle=[]): bool
{
    try{
        require_once __DIR__.'/sharky-template-notifications.php';
        $cfg=require __DIR__.'/database.php';
        $pdo=new PDO(
            "mysql:host={$cfg['host']};dbname={$cfg['dbname']};charset={$cfg['charset']}",
            $cfg['user'],
            $cfg['password'],
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]
        );
        $result=hache_sharky_notify_enrollment_confirmed($pdo,$alumno,$detalle);
        if(($result['queued']??false)===true)return true;
        $reason=(string)($result['reason']??'UNKNOWN');
        if(!in_array($reason,['SHARKY_DISABLED','OUTBOX_UNAVAILABLE'],true)){
            error_log('[notificaciones-inscripcion] WhatsApp de inscripción omitido: '.$reason);
        }
        return false;
    }catch(Throwable $e){
        error_log('[notificaciones-inscripcion] No se pudo preparar WhatsApp de inscripción: '.$e->getMessage());
        return false;
    }
}

function hache_notificar_nueva_inscripcion(array $alumno,string $tipoIngreso,array $detalle=[]): bool
{
    // La confirmación por WhatsApp es independiente de la alerta interna por correo.
    // Se ejecuta aquí porque este notificador canónico ya se dispara después del
    // commit tanto en el registro web como en las demás rutas de alta.
    hache_notificar_nueva_inscripcion_whatsapp($alumno,$detalle);

    $to=trim((string)(getenv('HACHE_ALERT_EMAIL_TO')?:''));
    if($to===''){
        error_log('[notificaciones-email] HACHE_ALERT_EMAIL_TO no está configurado; alerta omitida.');
        return false;
    }
    $alerta=hache_construir_alerta_nueva_inscripcion($alumno,$tipoIngreso,$detalle);
    return hache_enviar_correo_transaccional($to,$alerta['subject'],$alerta['body']);
}

function hache_resend_send(string $apiKey,string $from,string $fromName,string $to,string $subject,string $body,?string $idempotencyKey=null): bool
{
    if(!function_exists('curl_init')){
        throw new RuntimeException('La extensión cURL es necesaria para enviar correos.');
    }

    $payload=json_encode([
        'from'=>$fromName.' <'.$from.'>',
        'to'=>[$to],
        'subject'=>$subject,
        'text'=>$body,
    ],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);

    $headers=[
        'Authorization: Bearer '.$apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if($idempotencyKey!==null){
        $idempotencyKey=trim($idempotencyKey);
        if($idempotencyKey===''||strlen($idempotencyKey)>256||str_contains($idempotencyKey,"\r")||str_contains($idempotencyKey,"\n")){
            throw new InvalidArgumentException('Clave de idempotencia de correo inválida.');
        }
        $headers[]='Idempotency-Key: '.$idempotencyKey;
    }

    $ch=curl_init('https://api.resend.com/emails');
    if($ch===false)throw new RuntimeException('No se pudo iniciar la conexión con Resend.');

    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_POST=>true,
        CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_POSTFIELDS=>$payload,
        CURLOPT_CONNECTTIMEOUT=>8,
        CURLOPT_TIMEOUT=>20,
    ]);

    $response=curl_exec($ch);
    $httpCode=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $curlError=curl_error($ch);
    curl_close($ch);

    if($response===false)throw new RuntimeException('Resend no respondió: '.$curlError);
    $decoded=json_decode((string)$response,true);
    if($httpCode<200||$httpCode>=300){
        $message=is_array($decoded)?(string)($decoded['message']??$decoded['name']??'Error desconocido'):'Respuesta HTTP '.$httpCode;
        throw new RuntimeException('Resend: '.$message);
    }
    if(!is_array($decoded)||trim((string)($decoded['id']??''))===''){
        throw new RuntimeException('Resend no devolvió un identificador de correo.');
    }
    return true;
}
