<?php
declare(strict_types=1);

function registro_opciones_plan_regular():array
{
    return ['3','5'];
}

function registro_plan_regular_preferido(mixed $valor):?int
{
    return is_string($valor)&&in_array($valor,registro_opciones_plan_regular(),true)?(int)$valor:null;
}
