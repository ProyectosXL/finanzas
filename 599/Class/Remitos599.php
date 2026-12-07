<?php
/**
 * Remitos599
 * Las consultas de remitos, cobros, cheques y rendiciones (base central).
 * Es lo que era class/remitoEquis.php.
 *
 * Todas van con parametros (?): nada de lo que llega del request se pega en
 * el SQL. Para que den lo mismo que las viejas, que pegaban los valores entre
 * comillas:
 *   - el texto viaja como VARCHAR (Consultas599::texto), como los literales
 *     '...' de antes;
 *   - los importes viajan como el texto que imprimia PHP, y SQL Server los
 *     convierte igual que convertia el literal;
 *   - los LIKE '%x%' se arman en PHP (Consultas599::contiene);
 *   - las fechas siguen con SET DATEFORMAT YMD.
 *
 * Las lecturas que fallan lanzan RuntimeException (antes: die() con "Error en
 * sqlsrv_exec"). Las escrituras del cobro y la rendicion tambien (antes
 * algunas fallaban en silencio; ver el README).
 *
 * Se sacaron cargarCheque() y traerCheque(), que nadie llamaba, y la rama de
 * traerTodos($campo) con fechas fijas de 2022.
 */
require_once __DIR__ . '/Consultas599.php';

class Remitos599 {

    private $conn;

    /** La conexion a central, una sola por objeto (ver cid()) */
    private $cid = null;

    /** Si existe sj_administracion_cobros.fecha_cobro_original (ver tieneFechaCobroOriginal()) */
    private $fechaOriginal = null;

    function __construct(){

        require_once __DIR__.'/../../class/conexion.php';
        $this->conn = new Conexion;

    }

    /**
     * La conexion a central. Se abre la primera vez y todas las consultas
     * del objeto usan la misma: es lo que permite grabar el cobro, sus
     * cheques y sus remitos en una sola transaccion. (Antes cada metodo
     * abria su propia conexion.)
     */
    private function cid() {
        if ($this->cid === null) {
            $cid = $this->conn->conectar('central');

            if (!$cid) {
                throw new RuntimeException('No hay conexión con la base.');
            }

            $this->cid = $cid;
        }

        return $this->cid;
    }

    /** Empieza una transaccion en la conexion del objeto */
    public function empezarTransaccion() {
        if (!sqlsrv_begin_transaction($this->cid())) {
            throw new RuntimeException('No se pudo empezar la transacción: ' . self::errores());
        }
    }

    public function confirmarTransaccion() {
        if (!sqlsrv_commit($this->cid())) {
            throw new RuntimeException('No se pudo confirmar la transacción: ' . self::errores());
        }
    }

    /** Deshace la transaccion. No lanza: se llama cuando ya hubo un error. */
    public function deshacerTransaccion() {
        if ($this->cid !== null) {
            sqlsrv_rollback($this->cid);
        }
    }

    /** Clientes (o grupos) con remitos de los ultimos 700 dias, para Composicion */
    public function traerTodos(){

        $cid = $this->cid();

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

        return $this->filas($cid, $sql);

    }

    /** Los remitos de un cliente o de su grupo empresario */
    public function traerDetalle($codClient){

        $cid = $this->cid();

        $sql = "SET DATEFORMAT YMD
                SELECT * FROM
                (
                SELECT A.FECHA_MOV, ISNULL(C.GRUPO_EMPR, A.COD_PRO_CL) COD_PRO_CL, A.RAZON_SOCI, A.N_COMP, A.IMPORTE_TO, A.CANT_ART, A.GC_GDT_NUM_GUIA, A.CHEQUEADO, A.FECHA_CHEQUEADO FROM SJ_EQUIS_TABLE A
                LEFT JOIN STA14 B ON A.N_COMP = B.N_COMP
                LEFT JOIN (SELECT A.COD_CLIENT, A.GRUPO_EMPR, B.NOMBRE_GRU FROM GVA14 A INNER JOIN GVA62 B ON A.GRUPO_EMPR = B.GRUPO_EMPR) C ON A.COD_PRO_CL = C.COD_CLIENT
                WHERE B.ESTADO_MOV != 'A'
                ) A
                WHERE COD_PRO_CL = ?
                ORDER BY  A.COD_PRO_CL, A.N_COMP";

        return $this->filas($cid, $sql, [Consultas599::texto($codClient)]);

    }

    /** Marca el remito como chequeado. false si ya lo estaba o si no se pudo. */
    public function cambiarEstado ($remito) {

        $cid = $this->cid();

        // Primero verificar que el remito no esté ya chequeado
        $sqlCheck = "SELECT CHEQUEADO FROM SJ_EQUIS_TABLE WHERE N_COMP = ?";
        $stmtCheck = sqlsrv_query($cid, $sqlCheck, [Consultas599::texto($remito)]);

        if ($stmtCheck) {
            $row = sqlsrv_fetch_array($stmtCheck, SQLSRV_FETCH_ASSOC);
            if ($row && $row['CHEQUEADO'] == 1) {
                // Ya está chequeado, no hacer nada
                return false;
            }
        }

        $sql = "UPDATE SJ_EQUIS_TABLE SET CHEQUEADO = '1', FECHA_CHEQUEADO = GETDATE() WHERE N_COMP = ? AND (CHEQUEADO IS NULL OR CHEQUEADO = 0)";

        $stmt = sqlsrv_query($cid, $sql, [Consultas599::texto($remito)]);

        if ($stmt === false) {
            return false;
        }

        // Verificar que se actualizó al menos una fila
        return sqlsrv_rows_affected($stmt) > 0;

    }

    /**
     * MAX(ID) de los cheques. La pantalla muestra MAX + 1 como numero interno
     * del primer cheque nuevo, antes de grabarlo (el que queda es el que
     * devuelve altaCheque()).
     */
    public function traerChequeNumInterno (){

        $cid = $this->cid();

        $filas = $this->filas($cid, "SELECT ISNULL(MAX(ID),0) AS maximo FROM sj_administracion_cheques");

        return $filas[0]['maximo'];

    }

    /** Si ya hay un cobro de hoy del cliente con los mismos importes */
    public function buscarCobro ($cod_client, $importe_efectivo, $importe_cheque, $importe_total) {

        $cid = $this->cid();

        $sql = "SELECT * FROM sj_administracion_cobros
                WHERE cod_client = ?
                AND importe_efectivo = ?
                AND importe_cheque = ?
                AND importe_total = ?
                AND CAST (fecha_cobro AS DATE) = CAST (getdate() AS DATE)";

        $stmt = sqlsrv_query($cid, $sql, [
            Consultas599::texto($cod_client),
            Consultas599::texto($importe_efectivo),
            Consultas599::texto($importe_cheque),
            Consultas599::texto($importe_total)
        ]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo verificar si el cobro ya existe: ' . self::errores());
        }

        return sqlsrv_has_rows($stmt);

    }

    /**
     * Graba el cobro y devuelve su id (SCOPE_IDENTITY, como texto).
     *
     * El descuento se graba con un espacio al final, como lo grababa la
     * consulta vieja ('$valorDescontado ').
     */
    public function guardarCobro ($cod_client, $importe_efectivo, $importe_cheque, $importe_total, $nombreCliente, $valorDescontado, $username, $importe_deposito = 0, $importeDolares = 0, $cotizacionDolar = 0 ) {

        $cid = $this->cid();

        $sql = "INSERT INTO sj_administracion_cobros (cod_client, importe_efectivo, importe_cheque, importe_total, rendido, nombre_cliente, descuento, user_cobro, importe_deposito, importe_dolares, cotizacion_dolar)
                VALUES (?, ?, ?, ?, '0', ?, ?, ?, ?, ?, ?);
                SELECT SCOPE_IDENTITY() AS id";

        $stmt = sqlsrv_query($cid, $sql, [
            Consultas599::texto($cod_client),
            Consultas599::texto($importe_efectivo),
            Consultas599::texto($importe_cheque),
            Consultas599::texto($importe_total),
            Consultas599::texto($nombreCliente),
            Consultas599::texto($valorDescontado . ' '),
            Consultas599::texto($username),
            Consultas599::texto($importe_deposito),
            Consultas599::texto($importeDolares),
            Consultas599::texto($cotizacionDolar)
        ]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo grabar el cobro: ' . self::errores());
        }

        sqlsrv_next_result($stmt);
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

        if (!$row || $row['id'] === null) {
            throw new RuntimeException('No se pudo obtener el número del cobro grabado.');
        }

        return (string) $row['id'];

    }

    /** Asocia un remito al cobro. false si ya estaba asociado o si no se pudo. */
    public function guardarCobroRemito ($idCobro, $remito ) {

        $cid = $this->cid();

        // Verificar que no exista ya este registro
        $sqlCheck = "SELECT COUNT(*) as total FROM sj_administracion_cobros_por_remito WHERE id_cobro = ? AND num_rem = ?";
        $stmtCheck = sqlsrv_query($cid, $sqlCheck, [Consultas599::texto($idCobro), Consultas599::texto($remito)]);

        if ($stmtCheck) {
            $row = sqlsrv_fetch_array($stmtCheck, SQLSRV_FETCH_ASSOC);
            if ($row && $row['total'] > 0) {
                // Ya existe, no insertar duplicado
                return false;
            }
        }

        $sql = "INSERT INTO sj_administracion_cobros_por_remito (id_cobro, num_rem, rendido, fecha_rendido) VALUES (?, ?, '0', GETDATE())";

        $stmt = sqlsrv_query($cid, $sql, [Consultas599::texto($idCobro), Consultas599::texto($remito)]);

        if ($stmt === false) {
            return false;
        }

        // Verificar que se insertó correctamente
        return sqlsrv_rows_affected($stmt) > 0;

    }

    /**
     * Los remitos de una lista de numeros. Antes recibia la lista ya armada
     * como texto ('X1','X2') y la pegaba en el IN; ahora un ? por remito.
     *
     * @param string[] $remitos
     */
    public function traerRemito (array $remitos){

        $cid = $this->cid();
        $in = Consultas599::listaIn(array_map([Consultas599::class, 'texto'], $remitos));

        $sql = "SELECT * FROM SJ_EQUIS_TABLE WHERE N_COMP in ({$in['sql']}) ORDER BY FECHA_MOV ASC";

        return $this->filas($cid, $sql, $in['params']);

    }

    /**
     * Los cobros sin rendir, para Rendicion. Sin rendir, fecha_cobro es
     * todavia la fecha y hora del cobro (Rendir la pisa despues).
     */
    public function traerTodosLosCheques (){

        $cid = $this->cid();

        $sql = "SELECT ID, cod_client, MAX(importe_efectivo) importe_efectivo, MAX(importe_cheque) importe_cheque, importe_total, fecha_cobro, rendido,
                nombre_cliente, descuento, user_rinde, user_cobro, SUM(IMPORTE_TO) IMPORTE_TO,
                MAX(importe_dolares) importe_dolares, MAX(cotizacion_dolar) cotizacion_dolar FROM
                (
                SELECT A.*,C.IMPORTE_TO FROM sj_administracion_cobros A
                INNER JOIN sj_administracion_cobros_por_remito B ON A.ID = B.id_cobro
                INNER JOIN SJ_EQUIS_TABLE C ON B.num_rem = C.N_COMP collate Latin1_General_BIN
                WHERE A.rendido = 0
                ) A
                GROUP BY ID, cod_client, importe_total, fecha_cobro, rendido, nombre_cliente, descuento, user_rinde, user_cobro";

        return $this->filas($cid, $sql);

    }

    /** Marca el cobro como rendido. Pisa fecha_cobro con la de hoy, como siempre. */
    public function rendirCobro ($id, $userName = null){

        $cid = $this->cid();

        $sql = "UPDATE sj_administracion_cobros SET rendido = 1,user_rinde = ? ,fecha_cobro = getdate() where id = ?";

        $stmt = sqlsrv_query($cid, $sql, [Consultas599::texto($userName), Consultas599::texto($id)]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo rendir el cobro ' . $id . ': ' . self::errores());
        }

        return true;

    }

    /**
     * Rendiciones realizadas: los cobros rendidos entre dos dias, de un
     * usuario o de todos ($usuario vacio). Al rendir, rendirCobro() pisa
     * fecha_cobro con la fecha y hora de la rendicion: el rango es sobre esa.
     * Las fechas van como AAAAMMDD, que SQL Server lee igual con cualquier
     * idioma (AAAA-MM-DD en datetime depende del SET LANGUAGE).
     *
     * @param string $desde AAAA-MM-DD
     * @param string $hasta AAAA-MM-DD, incluido entero
     * @param string $usuario
     * @return array
     */
    public function traerRendiciones ($desde, $hasta, $usuario = ''){

        $cid = $this->cid();

        // La fecha y hora del cobro: la columna nueva si ya se corrio el
        // script, y si no, vacia (la pestana muestra "—")
        $fechaOriginal = $this->tieneFechaCobroOriginal()
            ? 'fecha_cobro_original'
            : 'CAST(NULL AS datetime) AS fecha_cobro_original';

        $sql = "SELECT id, cod_client, nombre_cliente, importe_efectivo, importe_cheque, importe_deposito,
                       importe_dolares, cotizacion_dolar, importe_total, fecha_cobro, user_rinde, user_cobro, "
                . $fechaOriginal . "
                FROM sj_administracion_cobros
                WHERE rendido = 1
                  AND fecha_cobro >= CAST(? AS date)
                  AND fecha_cobro < DATEADD(day, 1, CAST(? AS date))
                  AND (? = '' OR user_rinde = ?)
                ORDER BY fecha_cobro DESC, id DESC";

        $usuario = Consultas599::texto(trim((string) $usuario));

        return $this->filas($cid, $sql, [
            Consultas599::texto(str_replace('-', '', $desde)),
            Consultas599::texto(str_replace('-', '', $hasta)),
            $usuario,
            $usuario
        ]);

    }

    /**
     * Si ya se corrio sql/599_fecha_cobro_original.sql. La columna guarda la
     * fecha y hora en que se cargo el cobro, porque Rendir pisa fecha_cobro
     * con la de la rendicion (y Caja de Directores la usa asi). Mientras no
     * exista, el codigo sigue andando: no la lee, y al grabar la completa el
     * DEFAULT de la columna, sin tocar el INSERT.
     */
    public function tieneFechaCobroOriginal (){

        if ($this->fechaOriginal === null) {
            $f = $this->filas($this->cid(),
                "SELECT COL_LENGTH('sj_administracion_cobros', 'fecha_cobro_original') AS largo");
            $this->fechaOriginal = !empty($f) && $f[0]['largo'] !== null;
        }

        return $this->fechaOriginal;

    }

    /** Los usuarios que alguna vez rindieron, para el filtro de Rendiciones realizadas */
    public function usuariosQueRindieron (){

        $cid = $this->cid();

        $sql = "SELECT DISTINCT user_rinde FROM sj_administracion_cobros
                WHERE rendido = 1 AND user_rinde IS NOT NULL AND user_rinde <> ''
                ORDER BY user_rinde";

        return array_column($this->filas($cid, $sql), 'user_rinde');

    }

    public function asignarCobroPorCheque ($idCobro,$idCheque){

        $cid = $this->cid();

        $sql = "INSERT INTO sj_administracion_cobros_por_cheque (id_cobro, id_cheque) VALUES (?, ?)";

        $stmt = sqlsrv_query($cid, $sql, [Consultas599::texto($idCobro), Consultas599::texto($idCheque)]);

        if ($stmt === false) {
            throw new RuntimeException('No se pudo asociar el cheque ' . $idCheque . ' al cobro: ' . self::errores());
        }

        return true;

    }

    /**
     * Cheques recibidos: los cheques de los cobros, con filtro. Ordenados por
     * fecha del cheque, la mas nueva primero, y por id para que el orden sea
     * siempre el mismo (antes no tenia ORDER BY y lo decidia SQL Server).
     * El rango incluye el dia "hasta" entero (antes era BETWEEN con la
     * medianoche, y por eso el defecto era hoy y manana).
     */
    public function traerReporteTodosLosCheques ($inputBuscar, $selectEstado, $desde, $hasta){

        $cid = $this->cid();

        $sql ="SET dateformat YMD SELECT * from sj_administracion_cobros A
        INNER JOIN sj_administracion_cheques B ON B.cod_client = A.cod_client COLLATE Latin1_General_BIN
        INNER JOIN sj_administracion_cobros_por_cheque E ON E.id_cobro = A.id AND E.id_cheque = B.id
        LEFT JOIN (SELECT ID, BANCO NOMBRE_BANCO FROM RO_T_BANCOS) C ON b.banco = C.ID
        WHERE A.rendido LIKE ? AND (A.nombre_cliente LIKE ? OR B.id LIKE ? OR B.banco LIKE ? OR B.monto LIKE ? OR B.num_cheque LIKE ?) AND A.fecha_cobro >= CAST(? AS date) AND A.fecha_cobro < DATEADD(day, 1, CAST(? AS date))
        ORDER BY B.fecha_cheque DESC, B.id DESC";

        $buscar = Consultas599::texto(Consultas599::contiene($inputBuscar));

        return $this->filas($cid, $sql, [
            Consultas599::texto(Consultas599::contiene($selectEstado)),
            $buscar, $buscar, $buscar, $buscar, $buscar,
            Consultas599::texto($desde),
            Consultas599::texto($hasta)
        ]);

    }

    /** Los cobros sin rendir de remitos chequeados: las tarjetas de Composicion */
    public function traerEfectivoCheque () {

        $cid = $this->cid();

        $sql = " SELECT distinct a.* from sj_administracion_cobros a
        INNER JOIN sj_administracion_cobros_por_remito B ON B.id_cobro = a.id
        where a.rendido = 0
        and b.num_rem in
        (
        select distinct N_COMP collate Latin1_General_BIN from SJ_EQUIS_TABLE where CHEQUEADO = 1
        )";

        return $this->filas($cid, $sql);

    }

    public function traerBancos () {

        $cid = $this->cid();

        return $this->filas($cid, "SELECT * FROM RO_T_BANCOS ");

    }

    /** Detalle de remitos 599, con filtro */
    public function listarDetalleRemitos ($desde, $hasta, $selectEstado, $inputBuscar, $selectTalonario ) {

        $cid = $this->cid();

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
        WHERE (A.FECHA_MOV BETWEEN ? AND ?) AND (A.N_COMP LIKE ? OR A.RAZON_SOCI LIKE ? OR A.IMPORTE_TO LIKE ? OR A.CANT_ART LIKE ? OR A.GC_GDT_NUM_GUIA LIKE ?)
        AND A.estado LIKE ? AND A.N_COMP LIKE ?";

        $buscar = Consultas599::texto(Consultas599::contiene($inputBuscar));

        return $this->filas($cid, $sql, [
            Consultas599::texto($desde),
            Consultas599::texto($hasta),
            $buscar, $buscar, $buscar, $buscar, $buscar,
            Consultas599::texto(Consultas599::contiene($selectEstado)),
            Consultas599::texto(Consultas599::contiene($selectTalonario))
        ]);

    }

    /** Un cheque por id, para el modal de edicion */
    public function traerChequeDetalle ($idCheque) {

        $cid = $this->cid();

        return $this->filas($cid, "SELECT * FROM sj_administracion_cheques WHERE id = ?", [Consultas599::texto($idCheque)]);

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
     * @param string $monto "1500" o "1500.50" (Cobro599::montoDeCheque)
     * @param string $fechaCheque AAAA-MM-DD
     */
    public function actualizarCheque ($id, $nroCheque, $banco, $monto, $fechaCheque){
        $cid = $this->cid();

        $sql = "UPDATE sj_administracion_cheques SET num_cheque = ?, banco = ?, monto = ?, fecha_cheque = ? WHERE id = ?";

        $stmt = sqlsrv_query($cid, $sql, [
            Consultas599::texto(self::numeroComoSql($nroCheque)),
            Consultas599::texto((int) $banco),
            Consultas599::texto($monto),
            Consultas599::texto($fechaCheque),
            (int) $id
        ]);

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
       Agregados en la migracion a la app unica.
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
        $cid = $this->cid();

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
        $cid = $this->cid();

        $sql = "INSERT INTO sj_administracion_cheques (cod_client, num_cheque, banco, monto, fecha_cheque)
                VALUES (?, ?, ?, ?, ?);
                SELECT CAST(SCOPE_IDENTITY() AS INT) AS id";

        $stmt = sqlsrv_query($cid, $sql, [
            Consultas599::texto($codClient),
            Consultas599::texto($numeroDeCheque),
            Consultas599::texto($banco),
            Consultas599::texto($chequeMonto),
            Consultas599::texto($fechaCobro)
        ]);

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

        $cid = $this->cid();
        $in = Consultas599::listaIn($ids);

        return $this->filas($cid, "SELECT id, cod_client, monto FROM sj_administracion_cheques WHERE id IN ({$in['sql']})", $in['params']);
    }
}
