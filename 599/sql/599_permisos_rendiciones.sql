/* ============================================================================
   VALORES Y COBRANZAS 599 - CLAVE DE LA PESTAÑA RENDICIONES REALIZADAS
   ----------------------------------------------------------------------------
   Base   : apps (la de Gestionusuarios: FP_MODULOS, FP_PERMISOS,
            FP_ROL_PERMISO, FP_ROLES_PERMISOS_MAP)
   Orden  : DESPUES de 599_permisos.sql (necesita el modulo y sus claves) y
            ANTES de publicar el codigo de la pestaña.
   ----------------------------------------------------------------------------
   COMO SE CORRE

   Primero con @SOLO_MOSTRAR = 1 (es el valor por defecto): no inserta nada,
   solo lista. Se revisa, y despues se corre con @SOLO_MOSTRAR = 0, que
   inserta lo listado en una transaccion.

   QUE HACE

   1. La clave 599.tab.rendiciones en el modulo VALORES_COBRANZAS_599
      (resuelto por codigo), con descripcion "[Pestañas] texto", como las
      demas del modulo.

   2. La asigna a los roles que hoy tienen 599.tab.rendicion: quien ve los
      valores a rendir ve tambien las rendiciones hechas. Despues se puede
      sacar o dar a mano desde Gestionusuarios. Los roles con es_admin = 1 la
      ven igual, sin asignacion.

   Reejecutable: todo va con NOT EXISTS. No borra ni modifica nada.

   SI NO SE CORRE: la pestaña no aparece para nadie salvo el administrador.
   ========================================================================== */

SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @SOLO_MOSTRAR BIT = 1;   -- 1: solo lista. 0: inserta.

DECLARE @MOD_CODIGO VARCHAR(50) = 'VALORES_COBRANZAS_599';
DECLARE @CLAVE VARCHAR(100) = '599.tab.rendiciones';
DECLARE @BASE VARCHAR(100) = '599.tab.rendicion';

IF @SOLO_MOSTRAR = 1
    PRINT '*** @SOLO_MOSTRAR = 1: NO SE INSERTA NADA. Revisar los listados y correr con 0. ***';
ELSE
    PRINT '*** @SOLO_MOSTRAR = 0: se inserta lo listado. ***';

IF NOT EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO)
   OR NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS WHERE clave = @BASE)
BEGIN
    PRINT 'ERROR: no existe el modulo VALORES_COBRANZAS_599 o la clave 599.tab.rendicion. Primero 599_permisos.sql. No se hace nada.';
    RETURN;
END

DECLARE @PERMISOS TABLE (clave VARCHAR(100) PRIMARY KEY, nombre VARCHAR(100), descripcion VARCHAR(255));
INSERT INTO @PERMISOS VALUES
('599.tab.rendiciones',  N'Ver: Rendiciones realizadas',
                         N'[Pestañas] Ver las rendiciones hechas, por fecha y usuario, con sus cobros');

/* ---- 1. La clave ---- */
SELECT 'Clave' AS listado, P.clave, P.nombre, P.descripcion,
       CASE WHEN X.id IS NULL THEN 'se crea' ELSE 'ya existe: no se toca' END AS estado
FROM @PERMISOS P
LEFT JOIN dbo.FP_PERMISOS X ON X.clave = P.clave;

/* ---- 2. Los roles que la reciben ---- */
SELECT 'Roles que reciben la clave' AS listado, r.codigo AS rol, r.nombre,
    (SELECT COUNT(*) FROM dbo.FP_SOF_USUARIOS u WHERE u.rol_id = r.id AND u.activo = 1) AS usuarios_activos,
    CASE WHEN EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO x JOIN dbo.FP_PERMISOS n ON n.id = x.permiso_id
                      WHERE x.rol_id = r.id AND n.clave = @CLAVE) THEN 'ya la tiene' ELSE 'se asigna' END AS estado
FROM dbo.FP_ROLES_PERMISOS_MAP r
WHERE EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
              WHERE rp.rol_id = r.id AND p.clave = @BASE)
ORDER BY r.codigo;

IF @SOLO_MOSTRAR = 0
BEGIN
    BEGIN TRANSACTION;

    INSERT INTO dbo.FP_PERMISOS (modulo_id, clave, nombre, descripcion)
    SELECT m.id, P.clave, P.nombre, P.descripcion
    FROM @PERMISOS P
    CROSS JOIN (SELECT id FROM dbo.FP_MODULOS WHERE codigo = @MOD_CODIGO) m
    WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS X WHERE X.clave = P.clave);

    PRINT CONCAT('Claves: ', @@ROWCOUNT, ' nuevas.');

    INSERT INTO dbo.FP_ROL_PERMISO (rol_id, permiso_id)
    SELECT DISTINCT rp.rol_id, n.id
    FROM dbo.FP_ROL_PERMISO rp
    JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id AND p.clave = @BASE
    CROSS JOIN (SELECT id FROM dbo.FP_PERMISOS WHERE clave = @CLAVE) n
    WHERE NOT EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO x WHERE x.rol_id = rp.rol_id AND x.permiso_id = n.id);

    PRINT CONCAT('Roles: ', @@ROWCOUNT, ' asignaciones nuevas.');

    COMMIT TRANSACTION;
END

PRINT 'Listo.';
