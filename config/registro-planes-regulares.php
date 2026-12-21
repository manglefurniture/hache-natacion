<?php
declare(strict_types=1);

/** Opciones públicas de clases regulares activas en la sede. */
function registro_planes_regulares(PDO $pdo,string $sedeId,?string $planId=null):array
{
    $sql='SELECT id,sesiones_semana FROM planes WHERE sede_id=:s AND activo=1 AND sesiones_semana IN (3,5)';
    $params=[':s'=>$sedeId];
    if($planId!==null){
        $sql.=' AND id=:plan LIMIT 1 FOR UPDATE';
        $params[':plan']=$planId;
    }else{
        $sql.=' ORDER BY sesiones_semana,id';
    }
    $st=$pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
