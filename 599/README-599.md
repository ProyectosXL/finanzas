# Valores y Cobranzas 599

Cobranza de los remitos de los talonarios X00599 a X00604. Se arma el cobro de un cliente (efectivo, depósito, cheques y dólares), se rinde en tesorería y se consultan los cheques recibidos, el detalle de los remitos y el reporte mensual contra la venta.

Es **una sola app** con una entrada (`/finanzas/599/`), con el mismo esquema que el Informe Económico. Muestra seis pestañas, cada una según su permiso. El usuario sale de la sesión del HUB y los permisos se dan desde Gestionusuarios.

| Pestaña | `?tab=` | Lo que era |
| --- | --- | --- |
| Composición de cobro | `composicion` | `composicionDeRemitos.php` → `remitosPendientesDeCobro.php` → `cargaCobranza.php`, ahora los tres pasos dentro de la misma pestaña |
| Rendición de cobranzas | `rendicion` | `valoresRendir.php` |
| Rendiciones realizadas | `rendiciones` | Nueva: las rendiciones hechas, por fecha y usuario (ver [Rendiciones realizadas](#rendiciones-realizadas)) |
| Cheques recibidos | `cheques` | `reporteDeCheques.php` |
| Detalle de remitos 599 | `detalle` | `consultaDeRemitos.php` |
| Reporte de remitos 599 | `reporte` | `reporteRemitos.php` |

> **Todo el módulo vive en `599/`.** Lo único compartido con el resto del repo es `class/conexion.php`, `class/classEnv.php` e `images/`. Las rutas de este README son relativas a `599/`.

---

## Para pasar a producción

Este es el orden. Cada paso supone el anterior.

1. **Correr `sql/599_permisos.sql`** (base apps) con `@SOLO_MOSTRAR = 1`, que es como viene. No inserta nada: lista las claves, qué recibe cada rol y los roles sin matriz con sus usuarios. Revisar los listados y **correrlo con `@SOLO_MOSTRAR = 0`**.
2. **Publicar este código** junto con el cambio de Gestionusuarios y el de `centralizadores` (el ítem único de Finanzas y el de Dirección apuntando a `?tab=reporte`).
3. **No prender el módulo.** Queda con `activo = 0`, igual que Cashflow e Informe Económico: es un módulo satélite de FINAN y se entra desde el ítem *Valores y Cobranzas 599* del centralizador de Finanzas (o desde el de Dirección, al Reporte). Si se prende, el HUB lo muestra además como una tarjeta suelta. Si ya se prendió, se apaga así (base apps):
   ```sql
   UPDATE dbo.FP_MODULOS SET activo = 0 WHERE codigo = 'VALORES_COBRANZAS_599';
   ```
   Ni la app ni el centralizador miran `activo`: con el módulo apagado los permisos se leen igual.
4. **Verificar con un usuario de cada perfil**:
   - uno que cobra (Composición con Confirmar cobro y los botones de cheques);
   - uno que rinde (Rendición con el botón Rendir);
   - uno de Dirección (entra por el ítem de Dirección directo al Reporte);
   - uno sin permisos (no ve el ítem en Finanzas; si entra por URL ve "Acceso no autorizado").
5. **Correr `sql/599_baja_items_viejos.sql`** (base apps), primero con `@SOLO_MOSTRAR = 1` y después con `0`. Borra los 4 ítems viejos de Finanzas. Si no se corrió antes `599_permisos.sql` (el módulo o el ítem nuevo de Finanzas no existen), no hace nada.

| Script | Base | Cuándo | Si no se corre |
| --- | --- | --- | --- |
| `sql/599_permisos.sql` | apps | Antes de publicar | El módulo no existe: el ítem nuevo de Finanzas no aparece y a la app solo entra el administrador |
| `sql/599_baja_items_viejos.sql` | apps | Después de verificar | Los 4 ítems viejos quedan en Gestionusuarios sin uso. No rompe nada, pero confunden al asignar permisos |

Los dos son reejecutables. `599_permisos.sql` no borra ni modifica nada existente, y crea el módulo apagado (`activo = 0`), que es como se queda.

---

## Permisos

Módulo `VALORES_COBRANZAS_599` en `FP_MODULOS`. El código lo resuelve por código (`Auth599::MODULO_CODIGO`), nunca por id.

| Clave | Nombre | Habilita |
| --- | --- | --- |
| `hub.app.valores_cobranzas_599` | Acceso a Valores y Cobranzas 599 en Hub | Con el módulo apagado no muestra tarjeta. Cuenta como acceso al módulo: a los roles sin ítems de Finanzas configurados, el centralizador les muestra el ítem *Valores y Cobranzas 599* si tienen alguna clave del módulo |
| `599.tab.composicion` | Ver: Composición de cobro | La pestaña, los remitos pendientes y la carga de cobranza en modo consulta |
| `599.tab.rendicion` | Ver: Rendición de cobranzas | La pestaña |
| `599.tab.rendiciones` | Ver: Rendiciones realizadas | La pestaña (la da de alta `sql/599_permisos_rendiciones.sql`) |
| `599.tab.cheques` | Ver: Cheques recibidos | La pestaña |
| `599.tab.detalle` | Ver: Detalle de remitos 599 | La pestaña |
| `599.tab.reporte` | Ver: Reporte de remitos 599 | La pestaña |
| `599.cobrar` | Cobrar | Confirmar cobros y cargar cheques nuevos. Requiere ver Composición |
| `599.editar_cheques` | Editar cheques | Corregir cheques cargados en el cobro. **Requiere Cobrar** (y ver Composición) |
| `599.rendir` | Rendir | Rendir cobranzas. Requiere ver Rendición |

- Sin el permiso de ver, la pestaña no aparece y sus pedidos contestan 403.
- Sin el permiso de acción, el botón **no se dibuja** (Confirmar cobro, agregar cheque, editar cheque, Rendir) y el pedido contesta 403 igual.
- **Administrador** como en IE: sector Proyectos + `es_admin` / rol 1 / CONTROLTOTAL / FRANCOPERTUS. Entra a todo sin asignarle nada.
- **Falla cerrada**: sin sesión, sin padrón o ante un error de base no hay usuario y se niega todo.

### El mapa de acciones

Lo que pide cada acción de cada controller está en un solo lugar: `Auth599::ACCIONES`. Cada controller llama a `autorizar('<Controller>', $accion)` **una vez, antes del `switch`** (`Controller/comun.php`):

- sin usuario → **401**; sin permiso o acción no declarada → **403**; el cuerpo es `{success: false, message}`;
- devuelve el username del padrón, que es **el que se graba** en `user_cobro` y `user_rinde`. El usuario nunca sale del request.

| Controller | Acción | Pide |
| --- | --- | --- |
| Composicion | `listar`, `pendientes`, `bancos`, `proximoNroInterno`, `detalleCheque` | `599.tab.composicion` |
| Composicion | `registrarCheque`, `confirmarCobro` | `599.tab.composicion` + `599.cobrar` |
| Composicion | `actualizarCheque` | `599.tab.composicion` + `599.cobrar` + `599.editar_cheques` |
| Rendicion | `listar` | `599.tab.rendicion` |
| Rendicion | `rendir` | `599.tab.rendicion` + `599.rendir` |
| Rendiciones | `listar` | `599.tab.rendiciones` |
| Cheques | `listar` | `599.tab.cheques` |
| Detalle | `listar` | `599.tab.detalle` |
| Reporte | `datos` | `599.tab.reporte` |

Un `case` nuevo que nadie declaró en el mapa se rechaza, y `tests/test_auth.php` lo marca. Las pestañas dibujan los botones con el mismo mapa (`Auth599::puedeAccion`).

### La migración "igual que hoy"

`599_permisos.sql` le da a cada rol lo que hoy ve en el HUB:

| Si hoy ve el ítem… | Recibe |
| --- | --- |
| `finan.item.valores_y_cobranzas_599_composicion_de_cobro` | `599.tab.composicion`, `599.cobrar`, `599.editar_cheques` |
| `finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas` | `599.tab.rendicion`, `599.rendir` |
| `finan.item.valores_y_cobranzas_599_cheques_recibidos` | `599.tab.cheques` |
| `finan.item.valores_y_cobranzas_599_detalle_de_remitos_599` | `599.tab.detalle` |
| `direc.item.ventas_sucursales_reporte_remitos_599` | `599.tab.reporte` |
| cualquiera de los anteriores | además `hub.app.valores_cobranzas_599` |

"Ve el ítem hoy" replica el código actual:

- **La tarjeta del centralizador** (`sistemas/hub/index.php`): el rol entra a Finanzas o a Dirección si tiene alguna clave `hub.app.*` de ese módulo.
- **Los ítems** (`Menu::visible()` de `centralizadores/finan` y `centralizadores/direccion`): sin ninguna clave del módulo que no sea `hub.app.*`, el rol ve todos los ítems; con alguna, ve solo las asignadas.
- **Los roles `es_admin`** ven todo y reciben todo.

**Los roles sin matriz** (ninguna clave `hub.app.*`) **no reciben nada**. Para ellos el HUB decide con heurísticas por usuario: sector, nombre del rol, tipo. Eso no se puede llevar a un rol. El script los lista aparte, usuario por usuario, con lo que recibiría cada uno según esas heurísticas. Es una estimación para revisar y asignar a mano desde Gestionusuarios.

Además crea el ítem único de Finanzas, `finan.item.valores_y_cobranzas_599`, y se lo asigna a los roles que hoy tienen asignado alguno de los 4 ítems viejos.

`FP_USUARIO_PERMISO` queda fuera: el HUB no lo consulta.

---

## Estructura del código

| Capa | Archivo | Qué resuelve |
| --- | --- | --- |
| Entrada | `index.php` | Sesión (sin sesión → `/sistemas/login.php`), solapas permitidas, `?tab=`, "Acceso no autorizado" |
| Acceso | `Class/Auth599.php` | Padrón de Gestionusuarios, permisos, admin y el mapa `ACCIONES` |
| | `Class/Menu.php` | Las pestañas y la clave que pide cada una |
| Cuentas (puro) | `Class/Cobro599.php` | La tabla de Composición, las tarjetas y la **validación del cobro en el servidor** |
| | `Class/Consultas599.php` | `IN` con un `?` por elemento, `LIKE` armado en PHP, texto como `VARCHAR`, fechas |
| Base | `Class/Remitos599.php` | Remitos, cobros, cheques y rendiciones (base central). Todo con parámetros |
| | `Class/Reporte599.php` | El reporte mensual (base apps) |
| HTTP | `Controller/TabController.php` | El HTML de cada pestaña, con su permiso |
| | `Controller/comun.php` | Respuesta JSON y la guarda `autorizar()` |
| | `Controller/<Pestaña>Controller.php` | Las acciones de cada pestaña |
| Pantalla | `Tabs/`, `Js/599-*.js`, `Css/599.css` | Cada pestaña es un objeto `VC.tabs.<tab>` con `init()` |
| SQL | `sql/` | Los dos scripts de arriba y el de Rendiciones realizadas |
| Pruebas | `tests/` | `php 599/tests/run.php` (desde la raíz del repo) |

### Composición de cobro, paso a paso

Los tres pasos viven en la misma pestaña. Las migas de arriba vuelven al paso anterior, y al confirmar el cobro se vuelve a Composición, que se recarga (corre otra vez `EXEC SJ_EQUIS_SP`).

Lo que antes viajaba por la URL (`codCliente`, `importeAbonar`, `valorDescontado`) o por `sessionStorage`/`localStorage` (los remitos elegidos y los ids de los cheques) es ahora **el estado de la pestaña**. Dura lo que dura el cobro.

**Al confirmar, el servidor recalcula y valida** (`Cobro599::validar`). Con las mismas cuentas que hacía el navegador (`parseInt`, `parseFloat`, `Math.round`), un uso normal de la pantalla da exactamente lo mismo que antes. Controla:

- que los remitos sean del cliente o de su grupo empresario;
- que efectivo + depósito + cheques + round(U$S × cotización) sea el importe a cobrar, con el mismo descuento y redondeo;
- que con U$S haya cotización;
- que los cheques existan, sean del cliente y sumen lo cobrado en cheques.

Si algo no cierra, contesta **422** con el motivo y la pantalla lo muestra. Los remitos que ya estaban chequeados se saltean en silencio, como antes. Un cobro repetido (mismo cliente e importes, el mismo día) contesta 409 con el mensaje de siempre.

**Cheques**: el alta devuelve el id real del cheque (`SCOPE_IDENTITY`), y ese es el que se asocia al cobro. Si no se cargan cheques, no se asocia ninguno.

---

## Qué cambió respecto de las pantallas sueltas

Pensado para que funcione igual: los mismos datos, cuentas, totales y exportaciones. Lo que cambia a propósito:

- **El usuario que se graba** sale de la sesión. Antes llegaba por `?userName=` y los ítems del HUB lo mandaban vacío, así que `user_cobro` quedaba en blanco.
- **El cobro se valida en el servidor** (arriba). Antes se grababa lo que mandaba el navegador. Un cobro sin remitos, o con remitos que no son del cliente, ahora se rechaza.
- **Los ids de los cheques son los reales.** Antes la pantalla adivinaba `MAX(ID) + 1` antes de grabar y guardaba los ids en `localStorage`. Con dos personas cargando a la vez se cruzaban, y un cobro sin cheques podía asociar los del cobro anterior.
- **Todas las consultas van con parámetros.** Antes un nombre con apóstrofo rompía el SQL. Se verificó contra la base, solo con `SELECT`, que cada lectura devuelve las mismas filas que la consulta vieja.
- **Los errores de base se muestran** como mensaje en la pantalla. Antes eran un `die()` o una pantalla vacía. Grabar el cobro, asociar un cheque y rendir ahora avisan si fallan; antes algunas fallaban en silencio.
- **El cobro se graba en una transacción**: el cobro, la asociación de sus cheques y la de sus remitos (con la marca de chequeado). Si falla cualquier paso no queda nada grabado y la pantalla muestra el error. Antes eran pasos sueltos y un error a mitad de camino dejaba grabado lo anterior. Para eso `Remitos599` usa una sola conexión para todas sus consultas.
- **Las fechas mal formadas** en los filtros de Cheques y Detalle se reemplazan por la del defecto, en vez de hacer fallar la consulta.
- **Editar cheque** muestra y graba el monto real del cheque y su fecha. Antes le sacaba los puntos al valor de la base (`1500.00` pasaba a `150000`) y la fecha arrancaba en la de hoy. El monto lo interpreta el servidor (`Cobro599::montoDeCheque`).
- **Seleccionar todos y los totales** de Remitos pendientes y de Rendición toman todas las filas de la tabla que pasan el filtro de búsqueda, de todas las páginas. Antes solo veían la página visible de DataTables. Lo que suma el total es exactamente lo que se manda al confirmar o rendir: un tildado que queda afuera del filtro no cuenta. Al cambiar la búsqueda, el total se recalcula. (Rendición no tiene "seleccionar todos": nunca lo tuvo.)
- **Cheques recibidos** sale ordenado por fecha del cheque, la más nueva primero (y por número interno para desempatar). Antes no tenía `ORDER BY` y la tabla ordenaba por la primera columna; ahora muestra el orden del servidor y se puede reordenar haciendo clic en las columnas.
- **Rendir** espera la respuesta antes de decir "Guardada".
- **Rendición de cobranzas** muestra la fecha y hora del cobro y quién lo cobró. Mientras no se rinde, `fecha_cobro` es todavía la del cobro. Los totales se toman por clase de celda y no por posición, así una columna nueva no los corre.
- **Cheques recibidos**: la columna Rendido muestra quién rindió (`user_rinde`) y la fecha y hora de la rendición (`fecha_cobro` de un cobro rendido).
- **Cheques recibidos** abre con los últimos 7 días, contando hoy. El "hasta" del rango incluye el día entero: antes era un `BETWEEN` contra la medianoche, y por eso el defecto era "hoy y mañana".
- **Un solo scroll vertical**: la tabla de Composición ya no tiene su propio scroll (`scrollY`) dentro de la página, y la barra de solapas no muestra más una barrita vertical.
- **Encabezados de tabla fijos**: en todas las tablas, el encabezado queda pegado debajo de la barra de arriba al scrollear (`.vc-content .vc-tabla thead th`, sticky). Para que ande, ningún contenedor de una tabla puede tener `overflow`.
- **Composición de cobro** no muestra la miga "Composición de cobro" en el primer paso; aparece en los pasos siguientes, para volver.
- **Los diálogos tienen un estilo propio** (`VC.dialogo` en `Js/599-comun.js`, clase `vc-swal` en `Css/599.css`): botones de Bootstrap, Cancelar a la izquierda y la acción a la derecha. Los modales de cheques usan el mismo estilo (`vc-modal`). Además:
  - **Rendir** avisa si no hay cobros tildados y confirma con la cantidad y los totales de efectivo, cheques y dólares.
  - **Registrar el cobro** confirma con un resumen (cliente, remitos, efectivo, depósito, cheques, dólares y total).
  - En los dos, el pedido corre dentro del mismo diálogo: un error queda ahí para reintentar. La sesión vencida o la falta de permiso lo cierran y muestran el cartel de error.
  - **Cancelar cierra sin otro cartel**. Antes aparecía "La rendición fue cancelada", "El cobro fue cancelado", "Operación cancelada" o "El proceso fue cancelado".
- **Detalle**: un remito sin estado muestra la celda vacía, en vez de correr las columnas.
- **Toda salida al HTML se escapa** en el JS.

---

## Rendiciones realizadas

Pestaña de solo lectura, agregada después de la unificación. Muestra las rendiciones hechas entre dos fechas (por defecto, los últimos 30 días), de todos los usuarios o de uno.

- **Una fila por usuario y día**, con la hora de la primera y la última, la cantidad de cobros y los totales de efectivo, cheques, depósito, dólares y total. Arriba, las tarjetas con la cantidad de rendiciones, de cobros y el total del período.
- **Al hacer clic en una fila**, un diálogo con sus cobros: número de cobro, cliente, fecha y hora del cobro, quién cobró, hora de la rendición y los importes. Los cobros que se grabaron sin usuario (las pantallas viejas lo mandaban vacío) muestran "—".
- **Exportar** baja el detalle, un cobro por fila, con la fecha y el usuario de la rendición.

**Qué es una rendición.** La base no guarda un número de rendición: Rendir marca cada cobro por separado (`rendido = 1`, `user_rinde` y `fecha_cobro` con la fecha y hora del momento). La pestaña la reconstruye juntando los cobros que rindió un usuario en un mismo día (`Class/Rendiciones599.php`). Si alguien rinde dos veces el mismo día, aparecen juntas; las horas de cada cobro se ven en el detalle. Como Rendir pisa `fecha_cobro`, el rango de fechas es sobre la fecha de rendición.

**La fecha y hora del cobro** está en la columna `fecha_cobro_original`, que agrega `sql/599_fecha_cobro_original.sql` (base **central**). `fecha_cobro` sigue guardando la de la rendición porque así la usa Caja de Directores (`administracion/tesoreria/cajaDirectores/Class/Ingreso.php`).
- La columna tiene `DEFAULT GETDATE()`: cada cobro nuevo la graba solo, sin cambiar el INSERT, y Rendir no la toca.
- El script completa la de los cobros que ya existían con su `fecha_cobro`. Los que ya estaban rendidos quedan con la misma fecha y hora en el cobro y en la rendición, porque la del cobro ya se había perdido.
- El código anda con y sin la columna (`Remitos599::tieneFechaCobroOriginal`): el script se puede correr antes o después de publicar. Sin la columna, la fecha del cobro muestra "—".

**Para pasar a producción:**

1. **Correr `sql/599_permisos_rendiciones.sql`** (base apps) con `@SOLO_MOSTRAR = 1`, que es como viene: lista la clave y los roles que la reciben. Revisar y **correrlo con `@SOLO_MOSTRAR = 0`**. Da de alta `599.tab.rendiciones` y se la asigna a los roles que hoy tienen `599.tab.rendicion`. Es reejecutable y no borra ni modifica nada.
2. **Correr `sql/599_fecha_cobro_original.sql`** (base **central**), primero con `@SOLO_MOSTRAR = 1` y después con `0`.
3. Publicar el código. Si no se corre el script de permisos, la pestaña solo la ve el administrador.

Un número de rendición todavía no se guarda: queda pendiente.

---

## Pendientes y cosas que se encontraron

No se arreglaron, para no cambiar el funcionamiento:

- **Editar cheque**: al grabar, el número de cheque pierde los ceros a la izquierda, porque la consulta vieja lo mandaba como número; se conserva igual.
- **Rendición** pisa `fecha_cobro` con la fecha de rendición (pedido explícito: se mantiene, lo usa Caja de Directores). Desde `599_fecha_cobro_original.sql`, la del cobro queda en `fecha_cobro_original`.
- **Confirmar cobro** encadena varios carteles de SweetAlert cuando el saldo no cierra. Se les cambió solo el estilo. Ojo: si el saldo no es cero, el cartel "no coincide… ¿Desea continuar?" muestra "Guardado" al aceptar, pero no graba nada (como antes).
- **Datos históricos**: no se tocaron. Para ver cuántos cobros quedaron con un cheque vacío o de otro cliente:
  ```sql
  -- base central
  -- Cuenta cobros (no asociaciones): un cobro con dos cheques malos cuenta una vez
  SELECT
      COUNT(DISTINCT CASE WHEN ISNULL(LTRIM(RTRIM(pc.id_cheque)), '') = '' THEN pc.id_cobro END) AS cobros_con_cheque_vacio,
      COUNT(DISTINCT CASE WHEN ch.id IS NOT NULL AND ch.cod_client <> co.cod_client COLLATE Latin1_General_BIN THEN pc.id_cobro END) AS cobros_con_cheque_de_otro_cliente,
      COUNT(DISTINCT CASE WHEN ISNULL(LTRIM(RTRIM(pc.id_cheque)), '') <> '' AND ch.id IS NULL THEN pc.id_cobro END) AS cobros_con_cheque_inexistente,
      COUNT(DISTINCT pc.id_cobro) AS cobros_con_cheques
  FROM sj_administracion_cobros_por_cheque pc
  JOIN sj_administracion_cobros co ON CAST(co.id AS VARCHAR(200)) = pc.id_cobro
  LEFT JOIN sj_administracion_cheques ch ON CAST(ch.id AS VARCHAR(200)) = pc.id_cheque;
  ```
  Al 07/12/2026 da 173 cobros con cheque vacío, 1.239 con cheques de otro cliente y 3 con un cheque inexistente, sobre 2.628 cobros con cheques. De los 1.239, 1.230 tienen `importe_cheque = 0`: son cobros sin cheques que asociaron los del cobro anterior, que quedaban en `localStorage`. Pasa desde el 30/05/2023 hasta hoy. La app nueva ya no lo hace.

  Se decidió dejar esas asociaciones como están: no hay script de limpieza.
- **`Auth599` es una copia** de `AuthInformeEconomico` (y esta, del mecanismo de cashflow). Sacar la parte común a una clase compartida es el mismo pendiente que anota el README de IE.

---

## Pruebas

```
php 599/tests/run.php            todas
php 599/tests/run.php auth       solo las que contengan "auth"
```

| Archivo | Qué prueba |
| --- | --- |
| `test_menu.php` | Cada pestaña pide su clave; sin claves no hay pestañas; el admin ve todas; `?tab=`; sin sesión, nada |
| `test_auth.php` | Cada `case` declarado en el mapa y viceversa; la guarda una vez y antes del `switch`; cada acción pide lo de la tabla; acción no declarada rechazada; sin sesión, 401 |
| `test_permisos_sql.php` | Las claves del script son las del código; formato de las descripciones; la equivalencia; los dos scripts arrancan en modo solo mostrar |
| `test_consultas.php` | `IN` y `LIKE` con parámetros, texto como `VARCHAR`, fechas, y que ninguna clase ni controller pegue variables en el SQL |
| `test_cobro.php` | Las cuentas de Composición, cada rechazo de la validación del cobro y el monto y la fecha del modal de editar cheque |
| `test_transaccion.php` | Que todas las escrituras del cobro estén dentro de la transacción y que un error la deshaga |

Ninguna prueba escribe en la base.
