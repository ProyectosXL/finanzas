/* ============================================================================
   VALORES Y COBRANZAS 599 - ALTA EN GESTIONUSUARIOS Y MIGRACION DE ACCESOS
   ----------------------------------------------------------------------------
   Base   : apps (la de Gestionusuarios: FP_MODULOS, FP_PERMISOS,
            FP_ROL_PERMISO, FP_ROLES_PERMISOS_MAP, FP_SOF_USUARIOS)
   Orden  : 1 de 2. Se corre ANTES de publicar el codigo. El otro,
            599_baja_items_viejos.sql, va DESPUES de publicar y de verificar.
   ----------------------------------------------------------------------------
   COMO SE CORRE

   Primero con @SOLO_MOSTRAR = 1 (es el valor por defecto): no inserta nada,
   solo lista rol por rol que va a recibir. Se revisa, y despues se corre con
   @SOLO_MOSTRAR = 0, que inserta lo listado en una transaccion.

   QUE HACE

   1. El modulo en FP_MODULOS, por codigo VALORES_COBRANZAS_599, con
      activo = 0, y se QUEDA asi: como Cashflow e Informe Economico, es un
      satelite de FINAN y se entra desde el item del centralizador, no desde
      una tarjeta propia en el HUB (que es lo que aparece con activo = 1).
      Ni la app ni el centralizador miran activo. El PHP resuelve el modulo
      por este codigo (Auth599::MODULO_CODIGO): no hay ningun id en el codigo.

   2. Las claves del modulo, con descripcion "[Seccion] texto":
        hub.app.valores_cobranzas_599                     [Hub]
        599.tab.composicion, 599.tab.rendicion,
        599.tab.cheques, 599.tab.detalle, 599.tab.reporte [Pestañas]
        599.cobrar, 599.editar_cheques, 599.rendir        [Acciones]

   3. La migracion "igual que hoy": cada rol arranca con lo que hoy ve en el
      HUB, segun esta equivalencia:

        Si hoy ve el item ...                             Recibe
        finan.item.valores_y_cobranzas_599_composicion_de_cobro
                                                          599.tab.composicion,
                                                          599.cobrar,
                                                          599.editar_cheques
        finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas
                                                          599.tab.rendicion,
                                                          599.rendir
        finan.item.valores_y_cobranzas_599_cheques_recibidos
                                                          599.tab.cheques
        finan.item.valores_y_cobranzas_599_detalle_de_remitos_599
                                                          599.tab.detalle
        direc.item.ventas_sucursales_reporte_remitos_599  599.tab.reporte
        cualquiera de los anteriores                      ademas
                                                          hub.app.valores_cobranzas_599

      QUE ES "VER UN ITEM HOY". Replica las reglas del codigo de hoy:

        a) La tarjeta del centralizador en el HUB (sistemas/hub/index.php,
           usuarioTieneAccesoModuloHub): el rol entra a Finanzas (o a
           Direccion) si tiene alguna clave hub.app.* de ese modulo. Si tiene
           claves hub.app.* de otros modulos y ninguna de este ("matriz
           configurada"), no entra.
        b) Los items dentro del centralizador (centralizadores/finan y
           centralizadores/direccion, Menu::visible()): si el rol no tiene
           NINGUNA clave del modulo que no sea hub.app.*, ve todos los items;
           si tiene alguna, ve solo las que tiene asignadas.
        c) Los roles con es_admin = 1 hoy ven todo (el HUB y los dos
           centralizadores los dejan pasar sin mirar la matriz): reciben todas
           las claves.

      Los roles SIN MATRIZ (ninguna clave hub.app.*) NO reciben nada: para
      ellos el HUB decide con heuristicas por usuario (sector, nombre del rol,
      tipo de usuario), que no se pueden llevar a un rol. Se listan aparte,
      con sus usuarios activos y lo que recibiria cada uno segun esas
      heuristicas (es una ESTIMACION, para revisar a mano y asignar desde
      Gestionusuarios si corresponde).

      Los roles se resuelven por datos, nunca por id. FP_USUARIO_PERMISO
      queda fuera de la migracion: el HUB no lo consulta.

   4. El item nuevo del centralizador Finanzas,
      finan.item.valores_y_cobranzas_599, en el modulo FINAN (resuelto por
      codigo), igual que los crea Gestionusuarios (Estructura.php,
      crearPermisoModulo: clave en minusculas, descripcion "[Seccion] texto"),
      asignado a los roles que hoy tienen asignado EXPLICITAMENTE alguno de
      los 4 items viejos de Finanzas. Los que no tienen items de Finanzas
      configurados lo ven por la regla b), si tienen alguna clave del modulo
      nuevo (es un "modulo hijo" en centralizadores/finan/Class/Menu.php).

   Reejecutable: todo va con IF NOT EXISTS / NOT EXISTS. No borra ni modifica
   nada existente (los items viejos los borra 599_baja_items_viejos.sql).

   SI NO SE CORRE: el modulo no existe, el
   centralizador Finanzas no muestra el item nuevo y a la app solo entra el
   administrador (sector Proyectos + es_admin / CONTROLTOTAL).
   ========================================================================== */

SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @SOLO_MOSTRAR BIT = 1;   -- 1: solo lista. 0: inserta.

DECLARE @MOD_CODIGO VARCHAR(50) = 'VALORES_COBRANZAS_599';
DECLARE @HUB VARCHAR(100) = 'hub.app.valores_cobranzas_599';
DECLARE @ITEM_NUEVO VARCHAR(100) = 'finan.item.valores_y_cobranzas_599';

IF @SOLO_MOSTRAR = 1
    PRINT '*** @SOLO_MOSTRAR = 1: NO SE INSERTA NADA. Revisar los listados y correr con 0. ***';
ELSE
    PRINT '*** @SOLO_MOSTRAR = 0: se inserta lo listado. ***';

/* ---- Controles previos: los modulos de los centralizadores ---- */
IF NOT EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = 'FINAN')
   OR NOT EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = 'DIREC')
BEGIN
    PRINT 'ERROR: no existen los modulos FINAN y DIREC. No se hace nada.';
    RETURN;
END

/* ============================================================================
   Lo que se va a dar de alta
   ========================================================================== */

DECLARE @PERMISOS TABLE (clave VARCHAR(100) PRIMARY KEY, nombre VARCHAR(100), descripcion VARCHAR(255));
INSERT INTO @PERMISOS VALUES
(@HUB,                   N'Acceso a Valores y Cobranzas 599 en Hub',
                         N'[Hub] Composición y carga de cobranzas, rendición, cheques recibidos y remitos 599'),
('599.tab.composicion',  N'Ver: Composición de cobro',
                         N'[Pestañas] Ver la pestaña, los remitos pendientes y la carga de cobranza en modo consulta'),
('599.tab.rendicion',    N'Ver: Rendición de cobranzas',   N'[Pestañas] Ver la pestaña de valores a rendir'),
('599.tab.cheques',      N'Ver: Cheques recibidos',        N'[Pestañas] Ver la pestaña de cheques recibidos'),
('599.tab.detalle',      N'Ver: Detalle de remitos 599',   N'[Pestañas] Ver la pestaña de detalle de remitos 599'),
('599.tab.reporte',      N'Ver: Reporte de remitos 599',   N'[Pestañas] Ver la pestaña del reporte de remitos 599'),
('599.cobrar',           N'Cobrar',
                         N'[Acciones] Confirmar cobros y cargar cheques nuevos. Requiere ver Composición de cobro'),
('599.editar_cheques',   N'Editar cheques',
                         N'[Acciones] Corregir cheques cargados en el cobro. Requiere Cobrar'),
('599.rendir',           N'Rendir',
                         N'[Acciones] Rendir cobranzas. Requiere ver Rendición de cobranzas');

-- La equivalencia del punto 3
DECLARE @EQUIV TABLE (item VARCHAR(100), clave VARCHAR(100));
INSERT INTO @EQUIV VALUES
('finan.item.valores_y_cobranzas_599_composicion_de_cobro',   '599.tab.composicion'),
('finan.item.valores_y_cobranzas_599_composicion_de_cobro',   '599.cobrar'),
('finan.item.valores_y_cobranzas_599_composicion_de_cobro',   '599.editar_cheques'),
('finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas', '599.tab.rendicion'),
('finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas', '599.rendir'),
('finan.item.valores_y_cobranzas_599_cheques_recibidos',      '599.tab.cheques'),
('finan.item.valores_y_cobranzas_599_detalle_de_remitos_599', '599.tab.detalle'),
('direc.item.ventas_sucursales_reporte_remitos_599',          '599.tab.reporte');

-- Los items de hoy y su centralizador
DECLARE @ITEMS TABLE (item VARCHAR(100) PRIMARY KEY, centralizador VARCHAR(50));
INSERT INTO @ITEMS
SELECT DISTINCT item, CASE WHEN item LIKE 'direc.%' THEN 'DIREC' ELSE 'FINAN' END FROM @EQUIV;

IF EXISTS (SELECT 1 FROM @ITEMS I WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS p WHERE p.clave = I.item))
    PRINT 'AVISO: alguno de los 5 items viejos no existe en FP_PERMISOS. Nadie lo tiene asignado explicitamente.';

/* ============================================================================
   1. Modulo
   ========================================================================== */

IF EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO)
    PRINT 'El modulo VALORES_COBRANZAS_599 ya existe: no se toca.';
ELSE
    PRINT 'Se crea el modulo VALORES_COBRANZAS_599 con activo = 0.';

/* ============================================================================
   2. Claves
   ========================================================================== */

SELECT 'Claves del modulo' AS listado, P.clave, P.nombre, P.descripcion,
       CASE WHEN X.id IS NULL THEN 'se crea' ELSE 'ya existe: no se toca' END AS estado
FROM @PERMISOS P
LEFT JOIN dbo.FP_PERMISOS X ON X.clave = P.clave
ORDER BY P.clave;

IF EXISTS (SELECT 1 FROM dbo.FP_PERMISOS X JOIN @PERMISOS P ON P.clave = X.clave
           JOIN dbo.FP_MODULOS m ON m.id = X.modulo_id WHERE m.codigo <> @MOD_CODIGO)
    PRINT 'ATENCION: hay claves 599.* o hub.app.valores_cobranzas_599 colgadas de OTRO modulo. No se tocan; revisalas en Gestionusuarios.';

/* ============================================================================
   3. Migracion "igual que hoy"
   ========================================================================== */

-- Cada rol, con lo que hace falta para aplicar las reglas a), b) y c)
DECLARE @ROLES TABLE (
    rol_id INT PRIMARY KEY, codigo VARCHAR(100), nombre VARCHAR(200), es_admin BIT,
    matriz BIT,          -- tiene alguna clave hub.app.*
    finan_acceso BIT,    -- tiene alguna clave hub.app.* del modulo FINAN
    finan_config BIT,    -- tiene alguna clave de FINAN que no es hub.app.*
    direc_acceso BIT,
    direc_config BIT,
    categoria VARCHAR(20));

INSERT INTO @ROLES (rol_id, codigo, nombre, es_admin, matriz, finan_acceso, finan_config, direc_acceso, direc_config)
SELECT r.id, r.codigo, r.nombre, ISNULL(r.es_admin, 0),
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      WHERE rp.rol_id = r.id AND p.clave LIKE 'hub.app.%') THEN 1 ELSE 0 END,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id
                      WHERE rp.rol_id = r.id AND m.codigo = 'FINAN' AND p.clave LIKE 'hub.app.%') THEN 1 ELSE 0 END,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id
                      WHERE rp.rol_id = r.id AND m.codigo = 'FINAN' AND p.clave NOT LIKE 'hub.app.%') THEN 1 ELSE 0 END,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id
                      WHERE rp.rol_id = r.id AND m.codigo = 'DIREC' AND p.clave LIKE 'hub.app.%') THEN 1 ELSE 0 END,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id
                      WHERE rp.rol_id = r.id AND m.codigo = 'DIREC' AND p.clave NOT LIKE 'hub.app.%') THEN 1 ELSE 0 END
FROM dbo.FP_ROLES_PERMISOS_MAP r;

UPDATE @ROLES SET categoria = CASE WHEN es_admin = 1 THEN 'ADMIN'
                                   WHEN matriz = 1 THEN 'MATRIZ'
                                   ELSE 'SIN MATRIZ' END;

-- Que item ve hoy cada rol (solo ADMIN y MATRIZ)
DECLARE @VE TABLE (rol_id INT, item VARCHAR(100), PRIMARY KEY (rol_id, item));

INSERT INTO @VE (rol_id, item)
SELECT R.rol_id, I.item
FROM @ROLES R
CROSS JOIN @ITEMS I
WHERE R.categoria = 'ADMIN'                                         -- regla c)
   OR (R.categoria = 'MATRIZ' AND (
          (I.centralizador = 'FINAN' AND R.finan_acceso = 1         -- regla a)
           AND (R.finan_config = 0                                  -- regla b): sin items configurados ve todos
                OR EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                           WHERE rp.rol_id = R.rol_id AND p.clave = I.item)))
       OR (I.centralizador = 'DIREC' AND R.direc_acceso = 1
           AND (R.direc_config = 0
                OR EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                           WHERE rp.rol_id = R.rol_id AND p.clave = I.item)))));

-- Que clave recibe cada rol
DECLARE @RECIBE TABLE (rol_id INT, clave VARCHAR(100), PRIMARY KEY (rol_id, clave));

INSERT INTO @RECIBE (rol_id, clave)
SELECT DISTINCT V.rol_id, E.clave FROM @VE V JOIN @EQUIV E ON E.item = V.item
UNION
SELECT DISTINCT V.rol_id, @HUB FROM @VE V;

-- Listado 1: los roles que reciben claves
SELECT 'Roles que reciben claves' AS listado, R.codigo AS rol, R.nombre, R.categoria,
    (SELECT COUNT(*) FROM dbo.FP_SOF_USUARIOS u WHERE u.rol_id = R.rol_id AND u.activo = 1) AS usuarios_activos,
    (SELECT STRING_AGG(V.item, ', ') FROM @VE V WHERE V.rol_id = R.rol_id) AS items_que_ve_hoy,
    (SELECT STRING_AGG(X.clave, ', ') WITHIN GROUP (ORDER BY X.clave) FROM @RECIBE X WHERE X.rol_id = R.rol_id) AS recibe,
    (SELECT COUNT(*) FROM @RECIBE X JOIN dbo.FP_PERMISOS p ON p.clave = X.clave
     JOIN dbo.FP_ROL_PERMISO rp ON rp.permiso_id = p.id AND rp.rol_id = X.rol_id
     WHERE X.rol_id = R.rol_id) AS ya_tenia
FROM @ROLES R
WHERE EXISTS (SELECT 1 FROM @RECIBE X WHERE X.rol_id = R.rol_id)
ORDER BY R.categoria, R.codigo;

-- Listado 2: los roles SIN MATRIZ, usuario por usuario. NO se les inserta nada.
-- Lo que "recibiria" es una ESTIMACION con las heuristicas de
-- sistemas/hub/index.php (FINAN: sector Administracion/Finanzas, subsector
-- Tesoreria/Contabilidad, rol Direccion/Gerencia, tipo GERENCIA, admin de
-- Proyectos o clave finanzas.ver; DIREC: solo admin de Proyectos). Sin items
-- configurados, dentro del centralizador verian todos los items.
WITH U AS (
    SELECT R.codigo AS rol, R.nombre AS rol_nombre, u.username, u.nombre_completo,
        s.nombre AS sector, sub.nombre AS subsector, u.tipo,
        CASE WHEN s.codigo = 'PROYECTOS' OR s.nombre LIKE '%Proyectos%' OR s.nombre LIKE '%Innovaci%'
                  OR sub.nombre LIKE '%Innovaci%' THEN 1 ELSE 0 END AS es_proyectos,
        CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                          WHERE rp.rol_id = R.rol_id AND p.clave = 'estructura.ver') THEN 1 ELSE 0 END AS estructura_ver,
        CASE WHEN s.codigo = 'ADMINISTRACION' OR s.nombre LIKE '%Administra%' OR s.nombre LIKE '%Finanz%'
                  OR sub.nombre LIKE '%Tesor%' OR sub.nombre LIKE '%Contab%'
                  OR R.nombre LIKE '%Direcci%' OR R.nombre LIKE '%Gerenc%' OR UPPER(ISNULL(u.tipo, '')) = 'GERENCIA'
                  OR EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                             WHERE rp.rol_id = R.rol_id AND p.clave = 'finanzas.ver') THEN 1 ELSE 0 END AS finan_heur
    FROM @ROLES R
    JOIN dbo.FP_SOF_USUARIOS u ON u.rol_id = R.rol_id AND u.activo = 1
    LEFT JOIN dbo.FP_SECTORES s ON s.id = u.sector_id
    LEFT JOIN dbo.FP_SUBSECTORES sub ON sub.id = u.subsector_id
    WHERE R.categoria = 'SIN MATRIZ'
)
SELECT 'Roles SIN MATRIZ: no se inserta nada (estimacion)' AS listado, rol, rol_nombre, username, nombre_completo,
    sector, subsector, tipo,
    CASE WHEN finan_heur = 1 OR (es_proyectos = 1 AND estructura_ver = 1)
         THEN @HUB + ', 599.tab.composicion, 599.cobrar, 599.editar_cheques, 599.tab.rendicion, 599.rendir, 599.tab.cheques, 599.tab.detalle'
              + CASE WHEN es_proyectos = 1 AND estructura_ver = 1 THEN ', 599.tab.reporte' ELSE '' END
         ELSE '(nada: hoy no llegaria a Finanzas ni a Direccion)' END AS recibiria
FROM U
ORDER BY rol, username;

/* ============================================================================
   4. Item nuevo del centralizador Finanzas
   ========================================================================== */

SELECT 'Item nuevo de Finanzas' AS listado, R.codigo AS rol, R.nombre,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                      WHERE rp.rol_id = R.rol_id AND p.clave = @ITEM_NUEVO) THEN 'ya lo tiene' ELSE 'se asigna' END AS estado
FROM @ROLES R
WHERE EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
              JOIN @ITEMS I ON I.item = p.clave
              WHERE rp.rol_id = R.rol_id AND I.centralizador = 'FINAN')
ORDER BY R.codigo;

IF EXISTS (SELECT 1 FROM dbo.FP_PERMISOS WHERE clave = @ITEM_NUEVO)
    PRINT 'El item finan.item.valores_y_cobranzas_599 ya existe: no se toca.';
ELSE
    PRINT 'Se crea el item finan.item.valores_y_cobranzas_599 en el modulo FINAN.';

/* ============================================================================
   Escritura (solo con @SOLO_MOSTRAR = 0)
   ========================================================================== */

IF @SOLO_MOSTRAR = 0
BEGIN
    BEGIN TRANSACTION;

    -- 1. Modulo, apagado
    IF NOT EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO)
    BEGIN
        INSERT INTO dbo.FP_MODULOS (codigo, nombre, ruta_url, icono, activo, categoria, descripcion, orden, color, target_blank)
        VALUES (@MOD_CODIGO, N'Valores y Cobranzas 599', '/finanzas/599/', 'fa-money-check-dollar', 0,
                N'Administración & Finanzas',
                N'Composición y carga de cobranzas, rendición, cheques recibidos y remitos 599.',
                96,
                N'linear-gradient(135deg, #b45309 0%, #f59e0b 100%)',
                0);
        PRINT 'Creado el modulo VALORES_COBRANZAS_599 (activo = 0).';
    END

    DECLARE @MODULO INT = (SELECT id FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO);

    -- 2. Claves
    INSERT INTO dbo.FP_PERMISOS (modulo_id, clave, nombre, descripcion)
    SELECT @MODULO, P.clave, P.nombre, P.descripcion
    FROM @PERMISOS P
    WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS X WHERE X.clave = P.clave);

    PRINT CONCAT('Claves: ', @@ROWCOUNT, ' nuevas.');

    -- 3. Migracion
    INSERT INTO dbo.FP_ROL_PERMISO (rol_id, permiso_id)
    SELECT X.rol_id, p.id
    FROM @RECIBE X
    JOIN dbo.FP_PERMISOS p ON p.clave = X.clave
    JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id AND m.codigo = @MOD_CODIGO
    WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp WHERE rp.rol_id = X.rol_id AND rp.permiso_id = p.id);

    PRINT CONCAT('Migracion: ', @@ROWCOUNT, ' asignaciones nuevas.');

    -- 4. Item nuevo de Finanzas
    IF NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS WHERE clave = @ITEM_NUEVO)
    BEGIN
        INSERT INTO dbo.FP_PERMISOS (modulo_id, clave, nombre, descripcion)
        SELECT m.id, @ITEM_NUEVO, N'Valores y Cobranzas 599',
               N'[Valores y Cobranzas 599] Composición y carga de cobranzas, rendición, cheques recibidos y remitos 599'
        FROM dbo.FP_MODULOS m WHERE m.codigo = 'FINAN';
        PRINT 'Creado el item finan.item.valores_y_cobranzas_599.';
    END

    INSERT INTO dbo.FP_ROL_PERMISO (rol_id, permiso_id)
    SELECT DISTINCT rp.rol_id, n.id
    FROM dbo.FP_ROL_PERMISO rp
    JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
    JOIN @ITEMS I ON I.item = p.clave AND I.centralizador = 'FINAN'
    CROSS JOIN (SELECT id FROM dbo.FP_PERMISOS WHERE clave = @ITEM_NUEVO) n
    WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO x WHERE x.rol_id = rp.rol_id AND x.permiso_id = n.id);

    PRINT CONCAT('Item nuevo de Finanzas: ', @@ROWCOUNT, ' roles asignados.');

    COMMIT TRANSACTION;
END

/* ---- Control: el modulo va apagado, como los otros satelites de FINAN ---- */
IF EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO AND activo = 1)
    PRINT 'ATENCION: VALORES_COBRANZAS_599 esta con activo = 1 y el HUB lo muestra como tarjeta suelta. Se entra desde FINAN: UPDATE dbo.FP_MODULOS SET activo = 0 WHERE codigo = ''VALORES_COBRANZAS_599''.';

PRINT 'Listo.';
