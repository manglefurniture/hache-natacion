<?php
declare(strict_types=1);

require_once __DIR__.'/../config/registro-planes-regulares.php';
require_once __DIR__.'/../config/notificaciones-email.php';

function plan_check(bool $value,string $message):void
{
    if(!$value)throw new RuntimeException($message);
}

final class PlanFixturePdo extends PDO
{
    public string $sql='';
    public array $params=[];
    public array $result=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        $this->sql=$query;
        return new PlanFixtureStatement($this);
    }
}
final class PlanFixtureStatement extends PDOStatement
{
    public function __construct(private PlanFixturePdo $fixture){}
    public function execute(?array $params=null):bool
    {
        $this->fixture->params=$params??[];
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {
        return $this->fixture->result;
    }
}

$db=new PlanFixturePdo();
foreach(['monteverde','palapas'] as $site){
    $db->result=[['id'=>$site.'-3','sesiones_semana'=>3],['id'=>$site.'-5','sesiones_semana'=>5]];
    plan_check(registro_planes_regulares($db,$site)===$db->result,'Debe devolver los planes de cada sede.');
    plan_check($db->params===[':s'=>$site]&&str_contains($db->sql,'sede_id=:s AND activo=1 AND sesiones_semana IN (3,5)'),'Solo planes activos de 3/5 dentro de la sede.');
    plan_check(!str_contains($db->sql,'precio')&&!str_contains($db->sql,'FOR UPDATE'),'El GET no publica precios ni bloquea filas.');
    $db->result=[['id'=>$site.'-5','sesiones_semana'=>5]];
    plan_check(registro_planes_regulares($db,$site,$site.'-5')===$db->result,'El POST debe recuperar el plan elegido.');
    plan_check($db->params===[':s'=>$site,':plan'=>$site.'-5']&&str_contains($db->sql,'AND id=:plan LIMIT 1 FOR UPDATE'),'La elección debe revalidarse y bloquearse en la transacción.');
}
$db->result=[];
plan_check(registro_planes_regulares($db,'palapas','monteverde-3')===[],'Un plan no encontrado no debe sustituirse por otro.');
$reg=(string)file_get_contents(__DIR__.'/../public/registro.php');
plan_check(str_contains($reg,'<select id="plan_id" name="plan_id" required><option value="">Elige tu plan</option>'),'El selector de plan debe ser obligatorio y sin predeterminado.');
plan_check(str_contains($reg,"\$planesRegulares=\$tipo==='REGULAR'?registro_planes_regulares"),'El intensivo no debe consultar planes regulares.');
plan_check(str_contains($reg,"!in_array(\$old['plan_id'],array_column(\$planesRegulares,'id'),true)")&&str_contains($reg,"':plan'=>\$planRegular['id']??null"),'No guardar planes inválidos ni asignar planes a intensivos.');
plan_check(str_contains($reg,":plan,'PENDIENTE',:o"),'Elegir plan no confirma el registro.');
$alumno=['nombre'=>'Ejemplo','sede_nombre'=>'Palapas','estado_administrativo'=>'PENDIENTE'];
foreach([3,5] as $n){
    $detalle=['plan_clases_semana'=>$n,'fecha_inicio_preferida'=>true];
    $regular=hache_construir_alerta_nueva_inscripcion($alumno,'REGULAR',$detalle);
    $intensivo=hache_construir_alerta_nueva_inscripcion($alumno,'INTENSIVO',$detalle);
    plan_check(str_contains(implode(' ',array_filter($regular,'is_string')),'Plan elegido: '.$n.' clases por semana'),'El correo de regulares debe incluir la elección.');
    plan_check(!str_contains(implode(' ',array_filter($intensivo,'is_string')),'Plan elegido:'),'El correo de intensivo no debe incluir plan regular.');
}

echo "REGISTRO_PLAN_REGULAR_REGRESSION_OK\n";
