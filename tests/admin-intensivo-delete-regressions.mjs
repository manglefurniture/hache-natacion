import fs from 'node:fs';
import assert from 'node:assert/strict';

const read = p => fs.readFileSync(new URL(`../${p}`, import.meta.url), 'utf8');
const helper = read('config/intensivos-estado.php');
const historical = read('config/admin-historical-corrections.php');
const registro = read('public/registro.php');
const alta = read('api/alumnos.php');
const altaUi = read('public/agregar-alumno.php');
const intensivo = read('api/intensivo-alumnos.php');
const intensivoUi = read('public/intensivo-detalle.php');
const cursosApi = read('api/intensivos.php');
const cursosUi = read('public/intensivos.php');
const gestion = read('api/alumno-gestion.php');
const ficha = read('public/ficha-alumno.php');

assert.match(helper, /intensivo_lunes_semana_actual/);
assert.match(helper, /modify\('\+1 day'\)/);
assert.match(helper, /solo admite incorporación lunes o martes/);
assert.match(helper, /intensivo_inscripcion_abierta/);
assert.match(registro, /intensivo_lunes_proximo_mes_registro\(\)/, 'El registro del intensivo solo debe ofrecer los lunes del próximo mes.');
assert.match(registro, /Solo se muestran los lunes del próximo mes/);
assert.match(registro, /in_array\(\$old\['fecha_inicio'\],\$lunes,true\)/, 'El servidor debe usar la misma lista que el formulario.');
assert.match(registro, /registro_fecha_regular_valida\(\$old\['fecha_inicio'\],\$fechaMinRegular\)/, 'La fecha regular elegida debe validarse en el servidor.');
assert.ok(registro.includes('name="fecha_inicio" min="<?=e($fechaMinRegular)?>" value="<?=e($old[\'fecha_inicio\'])?>" required'), 'La fecha regular debe pedirse explícitamente.');

assert.match(altaUi, /curso_intensivo_id/);
assert.match(altaUi, /horario_intensivo_id/);
assert.match(alta, /INSERT INTO curso_intensivo_alumnos/);
assert.match(alta, /intensivo_inscripcion_abierta/);
assert.match(intensivo, /La ventana de inscripción de este curso cerró/);
assert.doesNotMatch(intensivo, /UPDATE alumnos SET plan_actual_id=NULL/);
assert.match(intensivo, /UPDATE alumnos SET estado_administrativo='PENDIENTE'/);

// La regla pública permanece cerrada, pero ADMIN dispone de un carril explícito,
// motivado y auditable para completar datos históricos atrasados.
assert.match(intensivo, /correccion_historica/);
assert.match(intensivo, /Escribe el motivo de la corrección histórica/);
assert.match(intensivo, /hache_admin_historical_overlap/);
assert.match(intensivo, /hache_admin_history\(\$pdo,\$alumnoId,'INTENSIVO'/);
assert.match(intensivo, /if\(\$historica\)exit;/, 'Una corrección histórica no debe disparar el correo de nueva inscripción.');
assert.match(intensivo,/if\(\$historica\)[\s\S]{0,500}WHERE a\.id=:id AND a\.sede_id=:s LIMIT 1 FOR UPDATE/,'La importación histórica de ADMIN debe poder recuperar un alumno de la sede aunque hoy esté en BAJA.');
assert.match(intensivo,/SELECT id,hora_inicio,hora_fin FROM horarios WHERE id=:id AND sede_id=:s AND activo=1 AND intensivo=1/,'La corrección histórica debe respetar la misma integridad de horarios activos que exige la base.');
assert.doesNotMatch(intensivo,/activo=1 OR :hist=1/,'El carril histórico no debe intentar saltarse el trigger de horarios activos.');
assert.match(historical, /INSERT INTO historial/);
assert.match(historical, /Corrección histórica administrativa/);
assert.match(intensivoUi, /Corrección histórica de ADMIN/);
assert.match(intensivoUi, /motivo_correccion/);
assert.match(intensivoUi, /sincronizar_fecha_inicio/);
assert.match(intensivoUi, /La inscripción normal está cerrada/);
assert.match(intensivoUi, /Observaciones/);

// ADMIN también debe poder crear el propio curso histórico que falta. La UI
// normal no ofrece lunes pasados: el carril histórico usa una fecha explícita,
// exige motivo y el backend vuelve a validar que la ventana ya esté cerrada.
assert.match(cursosUi, /Corrección histórica de ADMIN/);
assert.match(cursosUi, /fecha_inicio_historica/);
assert.match(cursosUi, /motivo_correccion/);
assert.match(cursosUi, /correccion_historica:hist/);
assert.match(cursosUi, /location\.href='\/intensivo-detalle\.php\?id='/,'Tras crear el curso histórico debe abrirse su detalle para cargar alumnos de inmediato.');
assert.match(cursosApi, /hache_admin_bool\(\$in\['correccion_historica'\]/);
assert.match(cursosApi, /\$requiereHistorica=!\$inscripcionAbierta/);
assert.match(cursosApi, /if\(\$requiereHistorica&&!\$historica\)/,'Un POST directo no debe poder crear un curso cerrado sin marcar la corrección histórica.');
assert.match(cursosApi, /if\(\$historica&&\$motivoHistorico===''/,'La creación histórica debe exigir motivo en backend.');
assert.match(cursosApi, /hache_admin_historical_note/);
assert.match(cursosApi, /Curso histórico creado correctamente/);

// Si el alumno todavía no existe, el mismo carril ADMIN debe poder crearlo
// directamente dentro del curso histórico sin abrir esa fecha al registro normal.
assert.match(altaUi, /OR ci\.id=:preset/,'Agregar alumno debe poder cargar el curso histórico exacto recibido desde su detalle.');
assert.match(altaUi, /data-historico=/);
assert.match(altaUi, /Corrección histórica de ADMIN/);
assert.match(altaUi, /motivo_correccion:hist\?obs:null/);
assert.match(alta, /hache_admin_bool\(\$input\['correccion_historica'\]/);
assert.match(alta, /if\(!\$abierta&&!\$historica\)/,'La ventana normal debe seguir bloqueando un curso cerrado.');
assert.match(alta, /\$estadoInicial=\(\$historica&&is_array\(\$curso\)/,'Un alta histórica terminada debe tener un estado actual seguro en vez de fingir una inscripción vigente.');
assert.match(alta, /hache_admin_history\(\$pdo,\$id,'INTENSIVO'/);
assert.match(alta, /if\(\$historica\)out\(\$respuesta,201\);/,'Una alta histórica no debe ejecutar el notificador de nueva inscripción.');
assert.match(alta,/SELECT id FROM horarios WHERE id=:id AND sede_id=:s AND activo=1 AND intensivo=1/,'Crear un alumno histórico también debe respetar horarios activos.');

assert.match(gestion, /password_verify\(\$password,\$hash\)/);
assert.match(gestion, /periodos_cerrados_alumno/);
assert.match(gestion, /p\.created_at,p\.invalidated_at/);
assert.match(gestion, /\$p\['invalidated_at'\]===null\|\|\(string\)\$p\['invalidated_at'\]>=\(string\)\$cerradoAt/, 'Una invalidación en el mismo segundo del cierre debe conservar el pago por falta de orden fiable');
assert.match(gestion, /SELECT responsable_id FROM alumno_responsable WHERE alumno_id=:a FOR UPDATE/);
assert.match(gestion, /DELETE r FROM responsables r LEFT JOIN alumno_responsable ar/);
assert.match(gestion, /ar\.responsable_id IS NULL/);
assert.match(gestion, /foreach\(\['pagos','reposiciones_regulares','asistencias'/);
assert.match(gestion, /\$n=borrar_por_alumno\(\$pdo,\$tabla,\$alumnoId\)/);
assert.match(gestion, /DELETE FROM alumnos WHERE id=:id AND sede_id=:s/);
assert.match(ficha, /Tu contraseña de administrador/);
assert.match(ficha, /accion:'ELIMINAR'/);
assert.match(ficha, /csrf:/);

console.log('OK: altas de intensivo, creación/corrección histórica ADMIN y eliminación administrativa protegidas.');
