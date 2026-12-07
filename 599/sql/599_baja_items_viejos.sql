/* ============================================================================
   VALORES Y COBRANZAS 599 - BAJA DE LOS ITEMS VIEJOS DE FINANZAS
   ----------------------------------------------------------------------------
   Base   : apps (la de Gestionusuarios: FP_PERMISOS, FP_ROL_PERMISO,
            FP_USUARIO_PERMISO)
   Orden  : 2 de 2. Se corre DESPUES de publicar el codigo y verificar con
            un usuario de cada perfil (README-599.md, "Para
            pasar a produccion", paso 5).
   ----------------------------------------------------------------------------
   COMO SE CORRE

   Primero con @SOLO_MOSTRAR = 1 (es el valor por defecto): lista lo que se
   borraria y no borra nada. Se revisa y se corre con @SOLO_MOSTRAR = 0, que
   borra en una transaccion.

   QUE HACE

   Borra los 4 items viejos del centralizador Finanzas, que apuntaban a los
   PHP sueltos borrados en esta version:

     finan.item.valores_y_cobranzas_599_composicion_de_cobro
     finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas
     finan.item.valores_y_cobranzas_599_cheques_recibidos
     finan.item.valores_y_cobranzas_599_detalle_de_remitos_599

   de FP_ROL_PERMISO y FP_USUARIO_PERMISO (sus asignaciones) y de
   FP_PERMISOS (el item), igual que el borrado de Gestionusuarios
   (Estructura.php, eliminarPermisoModulo).

   NO borra direc.item.ventas_sucursales_reporte_remitos_599: el item de
   Direccion sigue, ahora apuntando a /finanzas/599/?tab=reporte.

   GUARDA: no hace nada si no existen el modulo VALORES_COBRANZAS_599 o el
   item nuevo finan.item.valores_y_cobranzas_599 (es decir, si no se corrio
   599_permisos.sql): borrar los items viejos dejaria a sus usuarios sin
   acceso. No mira activo: el modulo va apagado, como Cashflow e IE, y se
   entra desde el item de FINAN.

   Reejecutable: si los items ya no estan, no hace nada.

   SI NO SE CORRE: los items viejos quedan en Gestionusuarios sin uso (el
   centralizador ya no los muestra). No rompe nada, pero confunden al asignar
   permisos.
   ========================================================================== */

SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @SOLO_MOSTRAR BIT = 1;   -- 1: solo lista. 0: borra.

IF @SOLO_MOSTRAR = 1
    PRINT '*** @SOLO_MOSTRAR = 1: NO SE BORRA NADA. Revisar el listado y correr con 0. ***';
ELSE
    PRINT '*** @SOLO_MOSTRAR = 0: se borra lo listado. ***';

IF NOT EXISTS (SELECT 1 FROM dbo.FP_MODULOS WHERE codigo = 'VALORES_COBRANZAS_599')
   OR NOT EXISTS (SELECT 1 FROM dbo.FP_PERMISOS WHERE clave = 'finan.item.valores_y_cobranzas_599')
BEGIN
    PRINT 'ERROR: no existen el modulo VALORES_COBRANZAS_599 o el item finan.item.valores_y_cobranzas_599. Primero 599_permisos.sql. No se hace nada.';
    RETURN;
END

DECLARE @VIEJOS TABLE (clave VARCHAR(100) PRIMARY KEY);
INSERT INTO @VIEJOS VALUES
('finan.item.valores_y_cobranzas_599_composicion_de_cobro'),
('finan.item.valores_y_cobranzas_599_rendicion_de_cobranzas'),
('finan.item.valores_y_cobranzas_599_cheques_recibidos'),
('finan.item.valores_y_cobranzas_599_detalle_de_remitos_599');

DECLARE @IDS TABLE (id INT PRIMARY KEY, clave VARCHAR(100));
INSERT INTO @IDS (id, clave)
SELECT p.id, p.clave
FROM dbo.FP_PERMISOS p
JOIN dbo.FP_MODULOS m ON m.id = p.modulo_id AND m.codigo = 'FINAN'
JOIN @VIEJOS V ON V.clave = p.clave;

IF NOT EXISTS (SELECT 1 FROM @IDS)
BEGIN
    PRINT 'Los items viejos ya no estan. Nada que hacer.';
    RETURN;
END

SELECT 'Items que se borran' AS listado, I.clave,
    (SELECT COUNT(*) FROM dbo.FP_ROL_PERMISO rp WHERE rp.permiso_id = I.id) AS asignaciones_a_roles,
    (SELECT STRING_AGG(r.codigo, ', ') FROM dbo.FP_ROL_PERMISO rp
     JOIN dbo.FP_ROLES_PERMISOS_MAP r ON r.id = rp.rol_id WHERE rp.permiso_id = I.id) AS roles,
    (SELECT COUNT(*) FROM dbo.FP_USUARIO_PERMISO up WHERE up.permiso_id = I.id) AS asignaciones_a_usuarios
FROM @IDS I
ORDER BY I.clave;

-- Control: los roles que tenian un item viejo deberian tener ya el nuevo
SELECT 'ATENCION: rol con item viejo y sin el item nuevo' AS listado, r.codigo AS rol, r.nombre
FROM dbo.FP_ROLES_PERMISOS_MAP r
WHERE EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN @IDS I ON I.id = rp.permiso_id WHERE rp.rol_id = r.id)
  AND NOT EXISTS (SELECT 1 FROM dbo.FP_ROL_PERMISO rp JOIN dbo.FP_PERMISOS p ON p.id = rp.permiso_id
                  WHERE rp.rol_id = r.id AND p.clave = 'finan.item.valores_y_cobranzas_599');

IF @SOLO_MOSTRAR = 0
BEGIN
    BEGIN TRANSACTION;

    DELETE rp FROM dbo.FP_ROL_PERMISO rp JOIN @IDS I ON I.id = rp.permiso_id;
    PRINT CONCAT('FP_ROL_PERMISO: ', @@ROWCOUNT, ' filas borradas.');

    DELETE up FROM dbo.FP_USUARIO_PERMISO up JOIN @IDS I ON I.id = up.permiso_id;
    PRINT CONCAT('FP_USUARIO_PERMISO: ', @@ROWCOUNT, ' filas borradas.');

    DELETE p FROM dbo.FP_PERMISOS p JOIN @IDS I ON I.id = p.id;
    PRINT CONCAT('FP_PERMISOS: ', @@ROWCOUNT, ' items borrados.');

    COMMIT TRANSACTION;
END

PRINT 'Listo.';
