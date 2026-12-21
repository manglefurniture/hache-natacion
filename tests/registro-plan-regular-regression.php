<?php
declare(strict_types=1);

require_once __DIR__.'/../config/registro-planes-regulares.php';
require_once __DIR__.'/../config/notificaciones-email.php';

function plan_check(bool $value,string $message):void
{
    if(!$value)throw new RuntimeException($message);
}

plan_check(registro_opciones_plan_regular()===['3','5'],'Solo se ofrecen 3 y 5 clases.');
foreach(['3','5'] as $plan)plan_check(registro_plan_regular_preferido($plan)===(int)$plan,'Plan válido.');
foreach(['','4','03','5.0','not-a-plan',null,[],3] as $invalido)plan_check(registro_plan_regular_preferido($invalido)===null,'No se debe aceptar otra opción o tipo.');
$reg=(string)file_get_contents(__DIR__.'/../public/registro.php');
plan_check(str_contains($reg,'<select id="plan_id" name="plan_id" required><option value="">Elige tu plan</option>'),'El selector de plan debe ser obligatorio y sin predeterminado.');
plan_check(str_contains($reg,'$planRegular=registro_plan_regular_preferido($old[\'plan_id\'])'),'Validación del plan en el bloque regular.');
plan_check(str_contains($reg,"Plan elegido: '.".'$planRegular'),'Se conserva la elección en observaciones.');
plan_check(str_contains($reg,",NULL,'PENDIENTE',:o"),'No asignar un plan activo ni confirmar el registro al recibir una preferencia.');
$alumno=['nombre'=>'Ejemplo','sede_nombre'=>'Palapas','estado_administrativo'=>'PENDIENTE'];
foreach([3,5] as $n){
    $detalle=['plan_clases_semana'=>$n,'fecha_inicio_preferida'=>true];
    $regular=hache_construir_alerta_nueva_inscripcion($alumno,'REGULAR',$detalle);
    $intensivo=hache_construir_alerta_nueva_inscripcion($alumno,'INTENSIVO',$detalle);
    plan_check(str_contains(implode(' ',array_filter($regular,'is_string')),'Plan elegido: '.$n.' clases por semana'),'El correo de regulares debe incluir la elección.');
    plan_check(!str_contains(implode(' ',array_filter($intensivo,'is_string')),'Plan elegido:'),'El correo de intensivo no debe incluir plan regular.');
}

echo "REGISTRO_PLAN_REGULAR_REGRESSION_OK\n";
