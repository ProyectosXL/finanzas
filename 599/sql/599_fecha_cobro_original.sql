/* ============================================================================
   VALORES Y COBRANZAS 599 - FECHA Y HORA ORIGINAL DEL COBRO
   ----------------------------------------------------------------------------
   Base   : CENTRAL (LAKER_SA: sj_administracion_cobros). No es la de
            Gestionusuarios, como los otros scripts de esta carpeta.
   Orden  : Antes o despues de publicar el codigo: el codigo anda con y sin
            la columna. Mientras no exista, Rendiciones realizadas muestra
            "—" en la fecha del cobro.
   ----------------------------------------------------------------------------
   COMO SE CORRE

   Primero con @SOLO_MOSTRAR = 1 (es el valor por defecto): no cambia nada,
   solo lista. Se revisa y se corre con @SOLO_MOSTRAR = 0, que hace todo en
   una transaccion.

   POR QUE

   Rendir pisa fecha_cobro con la fecha y hora de la rendicion, y asi la usa
   Caja de Directores (Ingreso.php: los ingresos de 599 por fecha de
   rendicion). Eso se mantiene. La fecha en que se cargo el cobro se perdia:
   queda guardada en la columna nueva.

   QUE HACE

   1. Agrega sj_administracion_cobros.fecha_cobro_original (datetime, NULL)
      con DEFAULT GETDATE(): cada cobro nuevo la graba sola al insertarse,
      sin cambiar el INSERT. Rendir no la toca.

   2. Completa la de los cobros que ya existen con su fecha_cobro:
        - sin rendir: es la fecha y hora real del cobro;
        - rendidos: es la de la rendicion (la del cobro ya no esta en
          ningun lado), asi que quedan con la misma fecha y hora en el cobro
          y en la rendicion.
      Solo completa las vacias: no pisa ninguna ya grabada.

   Reejecutable: si la columna ya existe no la vuelve a crear, y solo
   completa las vacias. No borra nada.

   SI NO SE CORRE: todo sigue igual que antes; Rendiciones realizadas no
   muestra la fecha y hora del cobro.
   ========================================================================== */

SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @SOLO_MOSTRAR BIT = 1;   -- 1: solo lista. 0: cambia.

IF @SOLO_MOSTRAR = 1
    PRINT '*** @SOLO_MOSTRAR = 1: NO SE CAMBIA NADA. Revisar el listado y correr con 0. ***';
ELSE
    PRINT '*** @SOLO_MOSTRAR = 0: se cambia lo listado. ***';

IF OBJECT_ID('dbo.sj_administracion_cobros') IS NULL
BEGIN
    PRINT 'ERROR: no existe sj_administracion_cobros. Esta es la base central? No se hace nada.';
    RETURN;
END

DECLARE @EXISTE BIT = CASE WHEN COL_LENGTH('dbo.sj_administracion_cobros', 'fecha_cobro_original') IS NULL THEN 0 ELSE 1 END;

IF @EXISTE = 1
    PRINT 'La columna fecha_cobro_original ya existe: no se crea.';
ELSE
    PRINT 'Se crea la columna fecha_cobro_original (datetime NULL, DEFAULT GETDATE()).';

-- Lo que se completa. Con la columna recien creada, son todos los cobros.
-- (La columna se nombra en SQL dinamico: si no existe, nombrarla en el
-- lote haria fallar todo el script antes de empezar.)
IF @EXISTE = 1
    EXEC sp_executesql N'
        SELECT ''Cobros que se completan'' AS listado,
               SUM(CASE WHEN rendido = 0 THEN 1 ELSE 0 END) AS sin_rendir,
               SUM(CASE WHEN rendido = 1 THEN 1 ELSE 0 END) AS rendidos,
               COUNT(*) AS total
        FROM dbo.sj_administracion_cobros
        WHERE fecha_cobro_original IS NULL;';
ELSE
    SELECT 'Cobros que se completan' AS listado,
           SUM(CASE WHEN rendido = 0 THEN 1 ELSE 0 END) AS sin_rendir,
           SUM(CASE WHEN rendido = 1 THEN 1 ELSE 0 END) AS rendidos,
           COUNT(*) AS total
    FROM dbo.sj_administracion_cobros;

IF @SOLO_MOSTRAR = 0
BEGIN
    BEGIN TRANSACTION;

    IF @EXISTE = 0
    BEGIN
        ALTER TABLE dbo.sj_administracion_cobros
            ADD fecha_cobro_original DATETIME NULL
            CONSTRAINT DF_sj_administracion_cobros_fecha_cobro_original DEFAULT (GETDATE());
        PRINT 'Columna creada.';
    END

    EXEC sp_executesql N'
        UPDATE dbo.sj_administracion_cobros
        SET fecha_cobro_original = fecha_cobro
        WHERE fecha_cobro_original IS NULL;
        PRINT CONCAT(''Cobros completados: '', @@ROWCOUNT, ''.'');';

    COMMIT TRANSACTION;
END

PRINT 'Listo.';
