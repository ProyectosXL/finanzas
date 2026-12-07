<?php
/**
 * Remitos599
 * Las consultas de remitos, cobros, cheques y rendiciones (base central).
 * Es lo que era class/remitoEquis.php.
 */
class Remitos599 {

    private $conn;

    function __construct(){

        require_once __DIR__.'/../../class/conexion.php';
        $this->conn = new Conexion;
        
    }

    public function traerTodos($campo = null){

        $cid = $this->conn->conectar('central');

        if($campo){
            $sql = "SET DATEFORMAT YMD SELECT A.*,C.rendido FROM SJ_EQUIS_TABLE A
            LEFT JOIN sj_administracion_cobros_por_remito B ON B.num_rem = A.N_COMP COLLATE Latin1_General_BIN
            LEFt JOIN sj_administracion_cobros C ON C.id = B.id_cobro WHERE (FECHA_MOV BETWEEN '2022-02-10 00:00:00.000' AND '2022-02-15 00:00:00.000') AND RAZON_SOCI LIKE '%$campo%'  AND C.rendido != 1 ORDER BY  COD_PRO_CL, N_COMP";

        }else{

            $sql = "SET DATEFORMAT YMD 
                    SELECT ISNULL(E.GRUPO_EMPR, A.COD_PRO_CL) COD_PRO_CL, ISNULL(E.NOMBRE_GRU, A.RAZON_SOCI) RAZON_SOCI, SUM(A.IMPORTE_TO) IMPORTE_TO, SUM(A.CANT_ART) CANT_ART, c.importe_total, A.CHEQUEADO
                    FROM SJ_EQUIS_TABLE A
                    LEFT JOIN sj_administracion_cobros_por_remito B ON B.num_rem = A.N_COMP COLLATE Latin1_General_BIN
                    LEFT JOIN sj_administracion_cobros C ON C.id = B.id_cobro
                    LEFT JOIN STA14 D ON A.N_COMP = D.N_COMP
                    LEFT JOIN (SELECT A.COD_CLIENT, A.GRUPO_EMPR, B.NOMBRE_GRU FROM GVA14 A INNER JOIN GVA62 B ON A.GRUPO_EMPR = B.GRUPO_EMPR) E ON A.COD_PRO_CL = E.COD_CLIENT
                    WHERE (A.FECHA_MOV >= GETDATE()-700) AND (C.rendido != 1 OR C.rendido IS NULL) AND D.ESTADO_MOV != 'A'
                    GROUP BY ISNULL(E.GRUPO_EMPR, A.COD_PRO_CL), ISNULL(E.NOMBRE_GRU, A.RAZON_SOCI), c.importe_total, A.CHEQUEADO, E.NOMBRE_GRU 
                    ORDER BY COD_PRO_CL";

        }

        $stmt = sqlsrv_query($cid, $sql);

        $v = [];
        
        try {
            
            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
    
                $v[] = $row;
    
            }
    
            return $v;
    
        }
        catch (\Throwable $th) {
            die("Error en sqlsrv_exec");
        }
    

    }

    
    public function traerDetalle($codClient){

        $cid = $this->conn->conectar('central');

        $sql = "SET DATEFORMAT YMD
                SELECT * FROM
                (
                SELECT A.FECHA_MOV, ISNULL(C.GRUPO_EMPR, A.COD_PRO_CL) COD_PRO_CL, A.RAZON_SOCI, A.N_COMP, A.IMPORTE_TO, A.CANT_ART, A.GC_GDT_NUM_GUIA, A.CHEQUEADO, A.FECHA_CHEQUEADO FROM SJ_EQUIS_TABLE A
                LEFT JOIN STA14 B ON A.N_COMP = B.N_COMP
                LEFT JOIN (SELECT A.COD_CLIENT, A.GRUPO_EMPR, B.NOMBRE_GRU FROM GVA14 A INNER JOIN GVA62 B ON A.GRUPO_EMPR = B.GRUPO_EMPR) C ON A.COD_PRO_CL = C.COD_CLIENT
                WHERE B.ESTADO_MOV != 'A'
                ) A
                WHERE COD_PRO_CL = '$codClient'
                ORDER BY  A.COD_PRO_CL, A.N_COMP";

        $stmt = sqlsrv_query($cid, $sql);
        $v=[];
     
        try {
            
            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
    
                $v[] = $row;
    
            }
    
            return $v;
    
        }
        catch (\Throwable $th) {
            die("Error en sqlsrv_exec");
        }
    


    }
    
    public function cambiarEstado ($remito) {
   
        $cid = $this->conn->conectar('central');
        
        // Primero verificar que el remito no esté ya chequeado
        $sqlCheck = "SELECT CHEQUEADO FROM SJ_EQUIS_TABLE WHERE N_COMP = '$remito'";
        $stmtCheck = sqlsrv_query($cid, $sqlCheck);
        
        if ($stmtCheck) {
            $row = sqlsrv_fetch_array($stmtCheck, SQLSRV_FETCH_ASSOC);
            if ($row && $row['CHEQUEADO'] == 1) {
                // Ya está chequeado, no hacer nada
                return false;
            }
        }
        
        $sql = "UPDATE SJ_EQUIS_TABLE SET CHEQUEADO = '1', FECHA_CHEQUEADO = GETDATE() WHERE N_COMP = '$remito' AND (CHEQUEADO IS NULL OR CHEQUEADO = 0)";

        try {
            $stmt = sqlsrv_query($cid, $sql);
            
            if ($stmt === false) {
                return false;
            }
            
            // Verificar que se actualizó al menos una fila
            $rowsAffected = sqlsrv_rows_affected($stmt);
            return $rowsAffected > 0;
    
        }
        catch (\Throwable $th) {
            return false;
        }

    }

    public function cargarCheque ($data){

        $cid = $this->conn->conectar('central');

        $numeroDeInterno = $data['numeroDeInterno'];
        $numeroDeCheque = $data['numeroDeCheque'];
        $banco = $data['banco'];
        $chequeMonto = $data['chequeMonto'];
        $fechaCobro = $data['fechaCobro'];
        $codClient = $data['codClient'];

        
        $sql = "INSERT INTO sj_administracion_cheques (cod_client, num_cheque, banco, monto, fecha_cheque) VALUES ('$codClient', '$numeroDeCheque', '$banco', '$chequeMonto', '$fechaCobro') ";
        
        try {
            $stmt = sqlsrv_query($cid, $sql);

    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }
    
    public function traerCheque ($codClient){

        $cid = $this->conn->conectar('central');
        
        $sql = "SELECT * FROM sj_administracion_cheques WHERE cod_client = '$codClient' ORDER BY num_cheque DESC";
        
        try {

            $stmt = sqlsrv_query($cid, $sql);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
    
                $v[] = $row;
    
            }
            
            return $v;
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }

    public function traerChequeNumInterno (){

        $cid = $this->conn->conectar('central');
        
        $sql = "SELECT ISNULL(MAX(ID),0) FROM sj_administracion_cheques";
        
        try {

            $stmt = sqlsrv_query($cid, $sql);

           $row = sqlsrv_fetch_array($stmt);
    
   
            return $row[0];
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }
    public function buscarCobro ($cod_client, $importe_efectivo, $importe_cheque, $importe_total) {

            
            $cid = $this->conn->conectar('central');
            
            $sql = "SELECT * FROM sj_administracion_cobros 
            WHERE cod_client = '$cod_client' 
            AND importe_efectivo = '$importe_efectivo' 
            AND importe_cheque = '$importe_cheque' 
            AND importe_total = '$importe_total' 
            AND CAST (fecha_cobro AS DATE) = CAST (getdate() AS DATE)";
  
            try {
    
                $stmt = sqlsrv_query($cid, $sql);

                $hasRows = sqlsrv_has_rows($stmt);
        
                return $hasRows;
               
            }
            catch (\Throwable $th) {
    
                die("Error en sqlsrv_exec");
    
            }


    }

    public function guardarCobro ($cod_client, $importe_efectivo, $importe_cheque, $importe_total, $nombreCliente, $valorDescontado, $username, $importe_deposito = 0, $importeDolares = 0, $cotizacionDolar = 0 ) {

        $cid = $this->conn->conectar('central');

        $sql = "INSERT INTO sj_administracion_cobros (cod_client, importe_efectivo, importe_cheque, importe_total, rendido, nombre_cliente, descuento, user_cobro, importe_deposito, importe_dolares, cotizacion_dolar) VALUES ('$cod_client', '$importe_efectivo', '$importe_cheque', '$importe_total','0','$nombreCliente', '$valorDescontado ', '$username', '$importe_deposito', '$importeDolares', '$cotizacionDolar')SELECT SCOPE_IDENTITY()";

        try {

            $stmt = sqlsrv_query($cid, $sql);

            $next_result = sqlsrv_next_result($stmt);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {

                $v[] = $row;

            }

            return ( $v[0][""]);
    
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }

    public function guardarCobroRemito ($idCobro, $remito ) {

        $cid = $this->conn->conectar('central');
        
        // Verificar que no exista ya este registro
        $sqlCheck = "SELECT COUNT(*) as total FROM sj_administracion_cobros_por_remito WHERE id_cobro = '$idCobro' AND num_rem = '$remito'";
        $stmtCheck = sqlsrv_query($cid, $sqlCheck);
        
        if ($stmtCheck) {
            $row = sqlsrv_fetch_array($stmtCheck, SQLSRV_FETCH_ASSOC);
            if ($row && $row['total'] > 0) {
                // Ya existe, no insertar duplicado
                return false;
            }
        }
        
        $sql = "INSERT INTO sj_administracion_cobros_por_remito (id_cobro, num_rem, rendido, fecha_rendido) VALUES ('$idCobro', '$remito', '0', GETDATE())";
   
        try {

            $stmt = sqlsrv_query($cid, $sql);
            
            if ($stmt === false) {
                return false;
            }
            
            // Verificar que se insertó correctamente
            $rowsAffected = sqlsrv_rows_affected($stmt);
            return $rowsAffected > 0;
    
        }
        catch (\Throwable $th) {
            return false;
        }

    }

    /**
     * Los remitos de una lista de numeros. Antes recibia la lista ya armada
     * como texto ('X1','X2') y la pegaba en el IN; ahora un ? por remito.
     *
     * @param string[] $remitos
     */
    public function traerRemito (array $remitos){

        $cid = $this->conn->conectar('central');
        $in = Consultas599::listaIn($remitos);

        $sql = "SELECT * FROM SJ_EQUIS_TABLE WHERE N_COMP in ({$in['sql']}) ORDER BY FECHA_MOV ASC";

        return $this->filas($cid, $sql, $in['params']);

    }

    public function traerTodosLosCheques (){

        $cid = $this->conn->conectar('central');
        
        $sql = "SELECT ID, cod_client, MAX(importe_efectivo) importe_efectivo, MAX(importe_cheque) importe_cheque, importe_total, fecha_cobro, rendido,
                nombre_cliente, descuento, user_rinde, SUM(IMPORTE_TO) IMPORTE_TO,
                MAX(importe_dolares) importe_dolares, MAX(cotizacion_dolar) cotizacion_dolar FROM
                (
                SELECT A.*,C.IMPORTE_TO FROM sj_administracion_cobros A
                INNER JOIN sj_administracion_cobros_por_remito B ON A.ID = B.id_cobro
                INNER JOIN SJ_EQUIS_TABLE C ON B.num_rem = C.N_COMP collate Latin1_General_BIN
                WHERE A.rendido = 0
                ) A
                GROUP BY ID, cod_client, importe_total, fecha_cobro, rendido, nombre_cliente, descuento, user_rinde";

        try {

            $stmt = sqlsrv_query($cid, $sql);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
    
                $v[] = $row;
    
            }
            
            return $v;
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }

    public function rendirCobro ($id, $userName = null){
        
        $cid = $this->conn->conectar('central');
        
        $sql = "UPDATE sj_administracion_cobros SET rendido = 1,user_rinde = '$userName' ,fecha_cobro = getdate() where id = '$id'";
        
        try {

            $stmt = sqlsrv_query($cid, $sql);
            
            return true;
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }

    public function asignarCobroPorCheque ($idCobro,$idCheque){

        $cid = $this->conn->conectar('central');
        
        $sql = "INSERT INTO sj_administracion_cobros_por_cheque (id_cobro, id_cheque) VALUES ('$idCobro', '$idCheque')";
        
   
        try {

            $stmt = sqlsrv_query($cid, $sql);
            
            return true;
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }


    public function traerReporteTodosLosCheques ($inputBuscar, $selectEstado, $desde, $hasta){

        $cid = $this->conn->conectar('central');

        $sql ="SET dateformat YMD SELECT * from sj_administracion_cobros A
        INNER JOIN sj_administracion_cheques B ON B.cod_client = A.cod_client COLLATE Latin1_General_BIN
        INNER JOIN sj_administracion_cobros_por_cheque E ON E.id_cobro = A.id AND E.id_cheque = B.id
        LEFT JOIN (SELECT ID, BANCO NOMBRE_BANCO FROM RO_T_BANCOS) C ON b.banco = C.ID 
        WHERE A.rendido LIKE '%$selectEstado%' AND (A.nombre_cliente LIKE '%$inputBuscar%' OR B.id LIKE '%$inputBuscar%' OR B.banco LIKE '%$inputBuscar%' OR B.monto LIKE '%$inputBuscar%' OR B.num_cheque LIKE '%$inputBuscar%') AND A.fecha_cobro BETWEEN '$desde' AND '$hasta' ";
        try {

            $stmt = sqlsrv_query($cid, $sql);
   
            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {
    
                $v[] = $row;
    
            }
            
            return $v;
    
        }
        catch (\Throwable $th) {

            die("Error en sqlsrv_exec");

        }

    }
    
    public function traerEfectivoCheque () {

        $cid = $this->conn->conectar('central');

        $sql = " SELECT distinct a.* from sj_administracion_cobros a
        INNER JOIN sj_administracion_cobros_por_remito B ON B.id_cobro = a.id 
        where a.rendido = 0
        and b.num_rem in 
        (
        select distinct N_COMP collate Latin1_General_BIN from SJ_EQUIS_TABLE where CHEQUEADO = 1
        )";

        try {

            $stmt = sqlsrv_query($cid, $sql);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {

                $v[] = $row;

            }
            
            return $v;

        }
            catch (\Throwable $th) {

                die("Error en sqlsrv_exec");

        }
    }

    public function traerBancos () {

        $cid = $this->conn->conectar('central');

        $sql = "SELECT * FROM RO_T_BANCOS ";
        
        try {

            $stmt = sqlsrv_query($cid, $sql);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {

                $v[] = $row;

            }
            
            return $v;

        }
            catch (\Throwable $th) {

                die("Error en sqlsrv_exec");

        }
    }
    
    public function listarDetalleRemitos ($desde, $hasta, $selectEstado, $inputBuscar, $selectTalonario ) {
        
        $cid = $this->conn->conectar('central');

        $sql = "SET DATEFORMAT YMD SELECT * FROM (
        SELECT A.*, F.NOMBRE_VEN, estado =
        CASE
            WHEN D.ESTADO_MOV = 'A' THEN 'ANULADO'
            when A.CHEQUEADO =  1 AND C.rendido = 0 THEN 'COBRADO'
            when A.CHEQUEADO = 1 AND C.rendido = 1 THEN 'RENDIDO'
            WHEN A.CHEQUEADO = 0 THEN 'DEBE'
        END
        FROM SJ_EQUIS_TABLE A 
        LEFT JOIN sj_administracion_cobros_por_remito B on a.N_COMP = B.num_rem collate Latin1_General_BIN
        LEFT JOIN sj_administracion_cobros C on C.id = B.id_cobro
        LEFT JOIN STA14 D on D.N_COMP = A.N_COMP
		LEFT JOIN GVA14 E ON D.COD_PRO_CL = E.COD_CLIENT
		LEFT JOIN GVA23 F ON E.COD_VENDED = F.COD_VENDED 
        )A
        WHERE (A.FECHA_MOV BETWEEN '$desde' AND '$hasta') AND (A.N_COMP LIKE '%$inputBuscar%' OR A.RAZON_SOCI LIKE '%$inputBuscar%' OR A.IMPORTE_TO LIKE '%$inputBuscar%' OR A.CANT_ART LIKE '%$inputBuscar%' OR A.GC_GDT_NUM_GUIA LIKE '%$inputBuscar%')
        AND A.estado LIKE '%$selectEstado%' AND A.N_COMP LIKE '%$selectTalonario%'";

        try {
            
            $stmt = sqlsrv_query($cid, $sql);


                    $v = [];

                    while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {

                        $v[] = $row;

                    }
                    
                    return $v;

                }
                    catch (\Throwable $th) {

                        die("Error en sqlsrv_exec");

                }

    }
    public function traerChequeDetalle ($idCheque) {

        $sql = "SELECT * FROM sj_administracion_cheques WHERE id = '$idCheque'";

        $cid = $this->conn->conectar('central');

        
        try {

            $stmt = sqlsrv_query($cid, $sql);

            $v = [];

            while ($row = sqlsrv_fetch_array($stmt,SQLSRV_FETCH_ASSOC)) {

                $v[] = $row;

            }
            
            return $v;

        }
            catch (\Throwable $th) {

                die("Error en sqlsrv_exec");

        }

    }
    /**
     * Corrige un cheque ya cargado.
     *
     * La consulta vieja ponia num_cheque y banco SIN comillas: SQL Server los
     * tomaba como numeros y los guardaba en la columna varchar sin los ceros a
     * la izquierda ("000123" quedaba "123"), y uno con letras hacia fallar el
     * UPDATE. Lo primero se conserva (numeroComoSql()) y lo segundo lo
     * rechaza el controller antes de llegar aca.
     *
     * @param int $id
     * @param string $nroCheque Solo digitos
     * @param int $banco
     * @param int $monto
     * @param string $fechaCheque AAAA-MM-DD
     */
    public function actualizarCheque ($id, $nroCheque, $banco, $monto, $fechaCheque){
        $cid = $this->conn->conectar('central');

        $sql = "UPDATE sj_administracion_cheques SET num_cheque = ?, banco = ?, monto = ?, fecha_cheque = ? WHERE id = ?";

        $stmt = sqlsrv_query($cid, $sql, [self::numeroComoSql($nroCheque), (string) (int) $banco, (int) $monto, $fechaCheque, (int) $id]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo actualizar el cheque ' . (int) $id . ': ' . self::errores());
        }
    }

    /**
     * Lo que guardaba SQL Server cuando recibia un numero sin comillas en una
     * columna de texto: los digitos sin ceros a la izquierda ('0' si eran
     * todos ceros).
     */
    public static function numeroComoSql($digitos) {
        $s = ltrim((string) $digitos, '0');

        return $s === '' ? '0' : $s;
    }

    /* ================================================================
       Agregados en la migracion a la app unica. Ya van con parametros.
       ================================================================ */

    /**
     * Corre las filas de una consulta parametrizada. Lanza si la consulta
     * falla, para que el controller conteste un error y no una lista vacia.
     */
    private function filas($cid, $sql, array $params = []) {
        $stmt = sqlsrv_query($cid, $sql, $params);

        if ($stmt === false) {
            throw new RuntimeException('Error al consultar la base: ' . self::errores());
        }

        $v = [];

        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $v[] = $row;
        }

        return $v;
    }

    private static function errores() {
        $e = sqlsrv_errors();

        return $e ? implode(' | ', array_map(function ($x) { return $x['message']; }, $e)) : 'sin detalle';
    }

    /** El SP que arma SJ_EQUIS_TABLE. Lo corren Composicion y Detalle al entrar, como hoy. */
    public function ejecutarSp() {
        $cid = $this->conn->conectar('central');

        // Igual que controller/ejecutarSpController.php: si el SP falla no se
        // corta la pantalla, se muestra lo que haya en la tabla.
        sqlsrv_query($cid, "EXEC SJ_EQUIS_SP");
    }

    /**
     * Da de alta un cheque y devuelve SU id (SCOPE_IDENTITY).
     *
     * Reemplaza a cargarCheque() + traerChequeNumInterno(): la pantalla vieja
     * adivinaba el numero interno como MAX(ID) + 1 antes de grabar y asociaba
     * al cobro ese numero adivinado; con dos personas cargando a la vez se
     * cruzaban. Los mismos campos y los mismos valores que cargarCheque().
     *
     * @return int
     */
    public function altaCheque($codClient, $numeroDeCheque, $banco, $chequeMonto, $fechaCobro) {
        $cid = $this->conn->conectar('central');

        $sql = "INSERT INTO sj_administracion_cheques (cod_client, num_cheque, banco, monto, fecha_cheque)
                VALUES (?, ?, ?, ?, ?);
                SELECT CAST(SCOPE_IDENTITY() AS INT) AS id";

        $stmt = sqlsrv_query($cid, $sql, [$codClient, $numeroDeCheque, $banco, $chequeMonto, $fechaCobro]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo guardar el cheque: ' . self::errores());
        }

        sqlsrv_next_result($stmt);
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

        if (!$row || empty($row['id'])) {
            throw new RuntimeException('No se pudo obtener el número interno del cheque guardado.');
        }

        return (int) $row['id'];
    }

    /**
     * Los cheques de una lista de ids: id, cod_client y monto. Para validar
     * al confirmar el cobro que existen, que son del cliente y cuanto suman.
     *
     * @param int[] $ids
     * @return array
     */
    public function chequesPorId(array $ids) {
        if (!$ids) {
            return [];
        }

        $cid = $this->conn->conectar('central');
        $in = Consultas599::listaIn($ids);

        return $this->filas($cid, "SELECT id, cod_client, monto FROM sj_administracion_cheques WHERE id IN ({$in['sql']})", $in['params']);
    }
}
