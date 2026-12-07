/* ============================================================================
   VALORES Y COBRANZAS 599 - LIMPIEZA DE CHEQUES MAL ASOCIADOS (OPCIONAL)
   ----------------------------------------------------------------------------
   Base   : central (LAKER_SA: sj_administracion_cobros,
            sj_administracion_cobros_por_cheque, sj_administracion_cheques)
   Orden  : OPCIONAL. NO es parte de "Para pasar a produccion". Se corre solo
            si Tesoreria lo aprueba, y en cualquier momento (no depende de la
            publicacion de la app).
   ----------------------------------------------------------------------------
   COMO SE CORRE

   Primero con @SOLO_MOSTRAR = 1 (es el valor por defecto): no borra nada,
   lista las asociaciones que se quitarian y un resumen. Se revisa con
   Tesoreria, y despues se corre con @SOLO_MOSTRAR = 0.

   EL PROBLEMA

   Las pantallas viejas guardaban los ids de los cheques del cobro en el
   localStorage del navegador y no los borraban. Un cobro SIN cheques
   (importe_cheque = 0) asociaba igual los cheques que habian quedado del
   cobro anterior, que en general era de otro cliente. Al 07/12/2026 son
   1.230 cobros con 3.161 asociaciones, desde el 30/05/2023. La app nueva ya
   no lo hace.

   QUE HACE (con @SOLO_MOSTRAR = 0, en una transaccion)

   1. Crea, si no existe, sj_administracion_cobros_por_cheque_limpieza_599,
      la copia de respaldo: cada asociacion que se quita, con el cliente del
      cobro, el del cheque, la fecha y el usuario de la limpieza.
   2. Copia ahi las asociaciones a quitar.
   3. Las borra de sj_administracion_cobros_por_cheque.

   Solo toca las asociaciones de cobros con importe_cheque = 0 (o NULL) cuyo
   cheque es de OTRO cliente. No toca los cheques (sj_administracion_cheques)
   ni los cobros. Las otras asociaciones de esos mismos cobros (cheque del
   mismo cliente o id_cheque vacio) se listan aparte y NO se tocan.

   Si lo copiado y lo borrado no dan la misma cantidad, deshace todo.

   PARA VOLVER ATRAS (devuelve lo borrado en una corrida):

     INSERT INTO sj_administracion_cobros_por_cheque (id_cobro, id_cheque)
     SELECT id_cobro, id_cheque
     FROM sj_administracion_cobros_por_cheque_limpieza_599
     WHERE fecha_limpieza = '<la fecha de la corrida>';

   Reejecutable: lo que ya se quito no vuelve a aparecer.

   SI NO SE CORRE: los cobros viejos siguen mostrando en "Cheques recibidos"
   cheques que no les corresponden. No afecta a los cobros nuevos.
   ========================================================================== */

SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @SOLO_MOSTRAR BIT = 1;   -- 1: solo lista. 0: respalda y borra.

IF @SOLO_MOSTRAR = 1
    PRINT '*** @SOLO_MOSTRAR = 1: NO SE BORRA NADA. Revisar con Tesoreria y correr con 0. ***';
ELSE
    PRINT '*** @SOLO_MOSTRAR = 0: se respalda y se borra lo listado. ***';

-- Las asociaciones a quitar
DECLARE @QUITAR TABLE (
    id_cobro VARCHAR(200), id_cheque VARCHAR(200),
    cod_client_cobro VARCHAR(50), cod_client_cheque VARCHAR(50),
    fecha_cobro DATETIME, nombre_cliente VARCHAR(200), monto_cheque DECIMAL(18, 2));

INSERT INTO @QUITAR
SELECT pc.id_cobro, pc.id_cheque, co.cod_client, ch.cod_client, co.fecha_cobro, co.nombre_cliente, ch.monto
FROM sj_administracion_cobros_por_cheque pc
JOIN sj_administracion_cobros co ON CAST(co.id AS VARCHAR(200)) = pc.id_cobro
JOIN sj_administracion_cheques ch ON CAST(ch.id AS VARCHAR(200)) = pc.id_cheque
WHERE ISNULL(co.importe_cheque, 0) = 0
  AND ch.cod_client <> co.cod_client COLLATE Latin1_General_BIN;

-- Resumen
SELECT 'Resumen' AS listado,
    COUNT(*) AS asociaciones_a_quitar,
    COUNT(DISTINCT id_cobro) AS cobros,
    MIN(fecha_cobro) AS desde,
    MAX(fecha_cobro) AS hasta
FROM @QUITAR;

-- El detalle, para revisar con Tesoreria
SELECT 'Asociaciones a quitar' AS listado, id_cobro, fecha_cobro, cod_client_cobro, nombre_cliente,
    id_cheque, cod_client_cheque, monto_cheque
FROM @QUITAR
ORDER BY fecha_cobro, id_cobro, id_cheque;

-- Informativo: lo que queda en esos mismos cobros y NO se toca
SELECT 'Otras asociaciones de esos cobros (NO se tocan)' AS listado, pc.id_cobro, pc.id_cheque,
    CASE WHEN ISNULL(LTRIM(RTRIM(pc.id_cheque)), '') = '' THEN 'id_cheque vacio'
         WHEN ch.id IS NULL THEN 'cheque inexistente'
         ELSE 'cheque del mismo cliente' END AS motivo
FROM sj_administracion_cobros_por_cheque pc
LEFT JOIN sj_administracion_cheques ch ON CAST(ch.id AS VARCHAR(200)) = pc.id_cheque
WHERE pc.id_cobro IN (SELECT id_cobro FROM @QUITAR)
  AND NOT EXISTS (SELECT 1 FROM @QUITAR q WHERE q.id_cobro = pc.id_cobro AND q.id_cheque = pc.id_cheque)
ORDER BY pc.id_cobro, pc.id_cheque;

IF @SOLO_MOSTRAR = 0
BEGIN
    IF NOT EXISTS (SELECT 1 FROM @QUITAR)
    BEGIN
        PRINT 'No hay nada para quitar.';
        RETURN;
    END

    IF OBJECT_ID('dbo.sj_administracion_cobros_por_cheque_limpieza_599') IS NULL
    BEGIN
        CREATE TABLE dbo.sj_administracion_cobros_por_cheque_limpieza_599 (
            id_cobro VARCHAR(200) NOT NULL,
            id_cheque VARCHAR(200) NOT NULL,
            cod_client_cobro VARCHAR(50) NULL,
            cod_client_cheque VARCHAR(50) NULL,
            fecha_limpieza DATETIME NOT NULL,
            usuario_limpieza NVARCHAR(128) NOT NULL);
        PRINT 'Creada la tabla de respaldo sj_administracion_cobros_por_cheque_limpieza_599.';
    END

    DECLARE @AHORA DATETIME = GETDATE();
    DECLARE @COPIADAS INT, @BORRADAS INT;

    BEGIN TRANSACTION;

    INSERT INTO dbo.sj_administracion_cobros_por_cheque_limpieza_599
        (id_cobro, id_cheque, cod_client_cobro, cod_client_cheque, fecha_limpieza, usuario_limpieza)
    SELECT pc.id_cobro, pc.id_cheque, q.cod_client_cobro, q.cod_client_cheque, @AHORA, SUSER_SNAME()
    FROM sj_administracion_cobros_por_cheque pc
    JOIN (SELECT DISTINCT id_cobro, id_cheque, cod_client_cobro, cod_client_cheque FROM @QUITAR) q
      ON q.id_cobro = pc.id_cobro AND q.id_cheque = pc.id_cheque;

    SET @COPIADAS = @@ROWCOUNT;

    DELETE pc
    FROM sj_administracion_cobros_por_cheque pc
    JOIN (SELECT DISTINCT id_cobro, id_cheque FROM @QUITAR) q
      ON q.id_cobro = pc.id_cobro AND q.id_cheque = pc.id_cheque;

    SET @BORRADAS = @@ROWCOUNT;

    IF @COPIADAS <> @BORRADAS
    BEGIN
        ROLLBACK TRANSACTION;
        PRINT CONCAT('ERROR: se copiaron ', @COPIADAS, ' y se iban a borrar ', @BORRADAS, '. Se deshizo todo, no cambio nada.');
        RETURN;
    END

    COMMIT TRANSACTION;

    PRINT CONCAT('Respaldadas y quitadas: ', @BORRADAS, ' asociaciones. Fecha de la corrida (para volver atras): ',
        CONVERT(VARCHAR(23), @AHORA, 121), '.');
END

PRINT 'Listo.';
