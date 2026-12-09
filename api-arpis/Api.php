<?php 
require_once("Rest.php");

class Api extends Rest 
{  
	private $_conn = NULL;  
	private $_connCMS = NULL;  
	private $_metodo;  
	private $_argumentos; 
	private $_sbs_no = 5;
	private $_ip_hq = "10.30.66.80";	
	
	public function __construct()
	{  
		header('Access-Control-Allow-Origin: *');
		header("Access-Control-Allow-Headers: *");
		header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
		header("Allow: GET, POST, PUT, DELETE");
		parent::__construct();  
		//$this->conectarDBOracle();  
		//$this->conectarDBOracleCms("127.0.0.1"); 
		ini_set('max_execution_time', 300);
	} 
	private function conectarDBOracle() { 
		$db ="(DESCRIPTION=
					(ADDRESS=
					  (PROTOCOL=TCP)
					  (HOST=127.0.0.1)
					  (PORT=1521)
					)
					(CONNECT_DATA=
					  (SERVER=dedicated)
					  (SERVICE_NAME=RPROODS)
					)
				  )";
		$usuario_db = $this->getVar("{iztDxOpIqg8YnpotWLK-jmzjm8hw6VAUdyFjA2nBchqq3Ls}");
		$pwd_db = $this->getVar("{N93q4_pYvVM_9LM1nqiEPutGLR8l-tMUzrdCk_woFECLv4PaE5Ad}");
		try
		{	
			$_conn = oci_connect($usuario_db, $pwd_db, $db, 'UTF8');
			if ($_conn) 
			{    
				return $_conn;
			}
		}
		catch (PDOException $e) 
		{  
			var_dump(PDOException);
			echo 'Falló la conexión: ' . $e->getMessage();  
		}  
	}
	private function conectarDBOracleCms($ip) { 
		$db ="(DESCRIPTION=
					(ADDRESS=
					  (PROTOCOL=TCP)
					  (HOST=$ip)
					  (PORT=1521)
					)
					(CONNECT_DATA=
					  (SERVER=dedicated)
					  (SERVICE_NAME=RPROODS)
					)
				  )";
		$usuario_db = $this->getVar("{iztDxOpIqg8YnpotWLK-jmzjm8hw6VAUdyFjA2nBchqq3Ls}");
		$pwd_db = $this->getVar("{N93q4_pYvVM_9LM1nqiEPutGLR8l-tMUzrdCk_woFECLv4PaE5Ad}");
		try
		{	
			$_connCMS = oci_connect($usuario_db, $pwd_db, $db);
			if ($_connCMS) 
			{    
				return $_connCMS;
			}
		}
		catch (PDOException $e) 
		{  
			echo 'Falló la conexión: ' . $e->getMessage();  
		}  
	}
	
	private function conectarDBOracleRpro9($ip) { 
		$db ="(DESCRIPTION=
					(ADDRESS=
					  (PROTOCOL=TCP)
					  (HOST=$ip)
					  (PORT=1521)
					)
					(CONNECT_DATA=
					  (SERVER=dedicated)
					  (SERVICE_NAME=RPROODS)
					)
				  )";
		$usuario_db = $this->getVar("{uiDlp2Onk3rPoKSNOhqPSQrsdT0Tzy6uUnvRItkkw6Wb4Zs}"); 
		$pwd_db = $this->getVar("{_DrfxKKXDtgyeZ3D6Dyyzto4frjxvw9WldSWWsy6SyuIv5rcRsdMlgQ}");
		try
		{	
			$_connCMS = oci_connect($usuario_db, $pwd_db, $db);
			if ($_connCMS) 
			{    
				return $_connCMS;
			}
		}
		catch (PDOException $e) 
		{  
			echo 'Falló la conexión: ' . $e->getMessage();  
		}  
	}

	// =====================================================================================
	// RPRO9: ORIGEN CONFIGURABLE (ORACLE / SQLSERVER)
	// Configuracion en REPORTUSER.TKP_CONFIGURACION_PRISM (BD local de la tienda), ACTIVO = 1:
	//   RPRO9_ORIGEN           ORACLE | SQLSERVER   (sin fila o ACTIVO <> 1 => ORACLE, comportamiento anterior)
	//   RPRO9_ORACLE_IP        IP Oracle RPro9      (PE: si no existe se usa IP_RPRO9, igual que antes)
	//   RPRO9_SQLSRV_SERVIDOR  / RPRO9_SQLSRV_PUERTO / RPRO9_SQLSRV_BD
	//   RPRO9_SQLSRV_USUARIO   / RPRO9_SQLSRV_PASSWORD  (aceptan valor encriptado {..} igual que getVar, o texto plano)
	//   RPRO9_SQLSRV_ODBC_DRIVER  driver ODBC a usar (default "SQL Server", incluido en Windows)
	// SQL Server: usa la primera extension PHP disponible, sin instalar nada adicional:
	//   1) pdo_sqlsrv  2) pdo_odbc  3) odbc   (con el driver ODBC "SQL Server" que trae Windows)
	// =====================================================================================
	private $_cfgRpro9 = null;
	private $_pdoRpro9 = null;
	private $_intentosRpro9 = array();

	private function getConfigRpro9() {
		if ($this->_cfgRpro9 !== null) {
			return $this->_cfgRpro9;
		}
		$cfg = array(
			'RPRO9_ORIGEN'          => 'ORACLE',
			'RPRO9_ORACLE_IP'       => '',
			'RPRO9_SQLSRV_SERVIDOR' => '',
			'RPRO9_SQLSRV_PUERTO'   => '1433',
			'RPRO9_SQLSRV_BD'       => '',
			'RPRO9_SQLSRV_USUARIO'  => '',
			'RPRO9_SQLSRV_PASSWORD' => '',
			'RPRO9_SQLSRV_ODBC_DRIVER' => 'SQL Server'
		);
		try {
			$conn = $this->conectarDBOracle();
			if ($conn) {
				$sql = "SELECT NOMBRE_CONFIGURACION, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM
						WHERE ACTIVO = 1 AND NOMBRE_CONFIGURACION IN ('" . implode("','", array_keys($cfg)) . "')";
				$stid = oci_parse($conn, $sql);
				if ($stid && @oci_execute($stid)) {
					while ($row = oci_fetch_assoc($stid)) {
						$k = strtoupper(trim($row['NOMBRE_CONFIGURACION']));
						if (array_key_exists($k, $cfg) && $row['VALOR'] !== null && trim($row['VALOR']) !== '') {
							$cfg[$k] = trim($row['VALOR']);
						}
					}
				} else {
					$this->escribe_log("Rpro9", "No se pudo leer TKP_CONFIGURACION_PRISM, se usa ORACLE por defecto");
				}
			}
		} catch (Exception $e) {
			$this->escribe_log("Rpro9", "Error leyendo configuracion: " . $e->getMessage());
		}
		// PE: la IP de Oracle RPro9 se sigue leyendo de IP_RPRO9 (misma consulta de siempre: getConfiguracionParamPRISM)
		if ($cfg['RPRO9_ORACLE_IP'] === '') {
			try {
				$ipJson = json_decode((string)$this->getConfiguracionParamPRISM("IP_RPRO9"), true);
				if (is_array($ipJson) && isset($ipJson[0]['VALOR']) && trim($ipJson[0]['VALOR']) !== '') {
					$cfg['RPRO9_ORACLE_IP'] = trim($ipJson[0]['VALOR']);
				}
			} catch (Exception $e) {
				$this->escribe_log("Rpro9", "Error leyendo IP_RPRO9: " . $e->getMessage());
			}
		}
		$cfg['RPRO9_ORIGEN'] = strtoupper($cfg['RPRO9_ORIGEN']);
		if ($cfg['RPRO9_ORIGEN'] !== 'SQLSERVER') {
			$cfg['RPRO9_ORIGEN'] = 'ORACLE';
		}
		$this->_cfgRpro9 = $cfg;
		return $cfg;
	}

	// Valor encriptado {...} (mismo formato que getVar) o texto plano
	private function valorConfigSeguro($valor) {
		$valor = trim((string)$valor);
		if (strlen($valor) > 2 && $valor[0] === '{' && substr($valor, -1) === '}') {
			$dec = $this->getVar($valor);
			return ($dec === null) ? '' : $dec;
		}
		return $valor;
	}

	private function pdoConsultarRpro9($pdo, $sql, $params) {
		$stmt = $pdo->prepare($sql);
		$stmt->execute(array_values($params));
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	// Ejecuta $sql (parametros ?) en el SQL Server de RPro9 con la primera extension disponible.
	// Devuelve las filas o lanza Exception con el detalle de cada intento.
	private function ejecutarSqlServerRpro9($sql, $params) {
		$cfg = $this->getConfigRpro9();
		$servidor = $cfg['RPRO9_SQLSRV_SERVIDOR'];
		$puerto   = preg_replace('/[^0-9]/', '', $cfg['RPRO9_SQLSRV_PUERTO']);
		$bd       = $cfg['RPRO9_SQLSRV_BD'];
		$usuario  = $this->valorConfigSeguro($cfg['RPRO9_SQLSRV_USUARIO']);
		$password = $this->valorConfigSeguro($cfg['RPRO9_SQLSRV_PASSWORD']);
		$driver   = str_replace(array('{', '}'), '', $cfg['RPRO9_SQLSRV_ODBC_DRIVER']);
		if ($servidor === '' || $bd === '' || $usuario === '') {
			throw new Exception('Configuracion SQL Server RPro9 incompleta en TKP_CONFIGURACION_PRISM');
		}
		$servidorPuerto = $servidor . ($puerto !== '' ? ',' . $puerto : '');
		$dsnOdbc = 'Driver={' . $driver . '};Server=' . $servidorPuerto . ';Database=' . $bd . ';';
		if (stripos($driver, 'ODBC Driver') !== false) {
			$dsnOdbc .= 'TrustServerCertificate=yes;';
		}
		$errores = array();
		$this->_intentosRpro9 = array();

		// 1) pdo_sqlsrv (Microsoft Drivers for PHP), si existe
		if (extension_loaded('pdo_sqlsrv')) {
			try {
				if ($this->_pdoRpro9 === null) {
					$this->_pdoRpro9 = new PDO("sqlsrv:Server=" . $servidorPuerto . ";Database=" . $bd . ";LoginTimeout=10;TrustServerCertificate=1",
						$usuario, $password, array(
							PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
							PDO::SQLSRV_ATTR_ENCODING => PDO::SQLSRV_ENCODING_UTF8
						));
				}
				return $this->pdoConsultarRpro9($this->_pdoRpro9, $sql, $params);
			} catch (Exception $e) {
				$this->_pdoRpro9 = null;
				$errores[] = 'pdo_sqlsrv: ' . $e->getMessage();
				$this->agregarIntentoRpro9('pdo_sqlsrv', $e);
			}
		}

		// 2) pdo_odbc (incluida en PHP para Windows)
		if (extension_loaded('pdo_odbc')) {
			try {
				if ($this->_pdoRpro9 === null) {
					$this->_pdoRpro9 = new PDO('odbc:' . $dsnOdbc, $usuario, $password, array(
						PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
					));
				}
				return $this->pdoConsultarRpro9($this->_pdoRpro9, $sql, $params);
			} catch (Exception $e) {
				$this->_pdoRpro9 = null;
				$errores[] = 'pdo_odbc: ' . $e->getMessage();
				$this->agregarIntentoRpro9('pdo_odbc', $e);
			}
		}

		// 3) odbc (funciones odbc_*)
		if (function_exists('odbc_connect')) {
			foreach ($params as $p) {
				// odbc_execute toma como NOMBRE DE ARCHIVO un parametro entre comillas simples
				$p = (string)$p;
				if (strlen($p) > 1 && $p[0] === "'" && substr($p, -1) === "'") {
					throw new Exception('Parametro no permitido');
				}
			}
			$conn = @odbc_connect($dsnOdbc, $usuario, $password);
			if (!$conn) {
				$errores[] = 'odbc: ' . odbc_errormsg();
				$this->_intentosRpro9[] = array('extension' => 'odbc (conexion)', 'sqlstate' => odbc_error(), 'codigo' => '', 'mensaje' => odbc_errormsg());
			} else {
				$stmt = @odbc_prepare($conn, $sql);
				if ($stmt && @odbc_execute($stmt, array_values($params))) {
					$rows = array();
					while ($row = odbc_fetch_array($stmt)) {
						$rows[] = $row;
					}
					odbc_close($conn);
					return $rows;
				}
				$errores[] = 'odbc: ' . odbc_errormsg($conn);
				$this->_intentosRpro9[] = array('extension' => 'odbc (consulta)', 'sqlstate' => odbc_error($conn), 'codigo' => '', 'mensaje' => odbc_errormsg($conn));
				odbc_close($conn);
			}
		}

		if (count($errores) === 0) {
			$this->_intentosRpro9[] = array('extension' => '(ninguna)', 'sqlstate' => 'SIN_EXTENSION', 'codigo' => '',
				'mensaje' => 'PHP no tiene habilitada pdo_sqlsrv, pdo_odbc ni odbc');
			throw new Exception('PHP no tiene habilitada ninguna extension para SQL Server (pdo_sqlsrv, pdo_odbc u odbc)');
		}
		throw new Exception(implode(' | ', $errores));
	}

	// Texto devuelto por drivers de Windows (Windows-1252) -> UTF-8
	private function aUtf8Rpro9($v) {
		$v = (string)$v;
		if ($v === '' || preg_match('//u', $v)) {
			return $v;
		}
		$conv = function_exists('iconv') ? @iconv('Windows-1252', 'UTF-8//IGNORE', $v) : false;
		if ($conv === false && function_exists('mb_convert_encoding')) {
			$conv = @mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
		}
		return ($conv !== false && $conv !== null) ? $conv : preg_replace('/[\x80-\xFF]/', '?', $v);
	}

	private function agregarIntentoRpro9($extension, $e) {
		$info = ($e instanceof PDOException && is_array($e->errorInfo)) ? $e->errorInfo : array();
		$sqlstate = isset($info[0]) && $info[0] !== '' ? $info[0] : (string)$e->getCode();
		if ($sqlstate === '' || $sqlstate === '0') {
			if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $e->getMessage(), $m)) {
				$sqlstate = $m[1];
			}
		}
		$this->_intentosRpro9[] = array(
			'extension' => $extension,
			'sqlstate'  => $sqlstate,
			'codigo'    => isset($info[1]) ? (string)$info[1] : '',
			'mensaje'   => $e->getMessage()
		);
	}

	private function diagnosticoRpro9($sqlstate, $mensaje) {
		$m = strtolower($mensaje);
		if (strpos($m, 'ssl') !== false || strpos($m, 'tls') !== false || strpos($m, 'security') !== false || strpos($m, 'seguridad') !== false) {
			return 'Falla de cifrado/TLS entre la tienda y el SQL Server (driver ODBC de Windows antiguo vs. protocolo exigido por el servidor).';
		}
		switch (strtoupper((string)$sqlstate)) {
			case '28000':
				return 'SQL Server RECHAZO EL LOGIN (error 18456). La red y el driver funcionan: el servidor respondio. '
					. 'Causas: contrasena distinta, trigger de login que filtra por IP/equipo/aplicacion, DENY CONNECT SQL, '
					. 'o sin acceso a la base por defecto. Revisar ERRORLOG del SQL Server (xp_readerrorlog 0,1,N\'18456\') '
					. 'a la hora de este registro: ahi figura el State y [CLIENT: IP de esta tienda].';
			case '08001':
			case '08S01':
				return 'No hay conexion de red con el SQL Server (IP/puerto incorrecto, firewall o servicio detenido).';
			case '08004':
				return 'El servidor rechazo la conexion (base de datos no disponible o sin acceso).';
			case 'IM002':
				return 'No existe el driver ODBC indicado en RPRO9_SQLSRV_ODBC_DRIVER en este equipo.';
			case 'HYT00':
			case 'HYT01':
				return 'Tiempo de espera agotado al conectar o consultar.';
			case '42S02':
			case 'S0002':
				return 'La tabla consultada no existe en la base destino (revisar esquema cms en RP9_BACKUP).';
			case '42000':
			case '37000':
				return 'Error de sintaxis o falta de permiso SELECT sobre las tablas (revisar db_datareader).';
			case 'SIN_EXTENSION':
				return 'Habilitar en php.ini extension=pdo_odbc (o odbc) y reiniciar Apache. No requiere instalar nada.';
			case 'CONFIG':
				return 'Completar RPRO9_SQLSRV_SERVIDOR / _BD / _USUARIO en REPORTUSER.TKP_CONFIGURACION_PRISM.';
		}
		return 'Ver mensaje del intento.';
	}

	// Escribe en Logs/AAAAMMDD_Rpro9.log un bloque autocontenido para reportar el error
	private function registrarErrorRpro9($origenBd, $sql, $params, $mensajeGeneral) {
		$ref = strtoupper(substr(md5(uniqid('', true)), 0, 8));
		try {
			$cfg = $this->getConfigRpro9();
			$llamador = '';
			foreach (debug_backtrace() as $f) {
				if (isset($f['function']) && !in_array($f['function'], array('registrarErrorRpro9', 'consultarRpro9', 'call_user_func', 'call_user_func_array', 'invokeArgs'))) {
					$llamador = $f['function'];
					break;
				}
			}
			$pass = $this->valorConfigSeguro($cfg['RPRO9_SQLSRV_PASSWORD']);
			$pdoDrivers = class_exists('PDO') ? implode(', ', PDO::getAvailableDrivers()) : '(sin PDO)';
			$sep = str_repeat('=', 90);
			$l = array();
			$l[] = $sep;
			$l[] = 'ERROR RPRO9   ref: ' . $ref;
			$l[] = $sep;
			$l[] = 'Fecha/hora         : ' . date('Y-m-d H:i:s T (P)');
			$l[] = 'Endpoint           : api-arpis/Api.php?url=' . (isset($_REQUEST['url']) ? $_REQUEST['url'] : '') . '  (funcion ' . $llamador . ')';
			$l[] = 'Equipo tienda      : ' . gethostname() . '  IP servidor ' . (isset($_SERVER['SERVER_ADDR']) ? $_SERVER['SERVER_ADDR'] : '?')
				. '  IP POS cliente ' . (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '?');
			$l[] = 'Sistema / PHP      : ' . php_uname('s r v') . ' | PHP ' . PHP_VERSION . ' ' . (PHP_INT_SIZE * 8) . ' bits '
				. ((defined('ZEND_THREAD_SAFE') && ZEND_THREAD_SAFE) ? 'TS' : 'NTS');
			$l[] = 'Extensiones        : pdo_sqlsrv=' . (extension_loaded('pdo_sqlsrv') ? 'SI' : 'NO')
				. ' pdo_odbc=' . (extension_loaded('pdo_odbc') ? 'SI' : 'NO')
				. ' odbc=' . (function_exists('odbc_connect') ? 'SI' : 'NO') . ' | PDO drivers: ' . $pdoDrivers;
			$l[] = 'Origen configurado : ' . $cfg['RPRO9_ORIGEN'];
			if ($origenBd === 'SQLSERVER') {
				$l[] = 'Destino SQL Server : ' . $cfg['RPRO9_SQLSRV_SERVIDOR'] . ',' . $cfg['RPRO9_SQLSRV_PUERTO']
					. '  BD ' . $cfg['RPRO9_SQLSRV_BD'] . '  driver ODBC {' . $cfg['RPRO9_SQLSRV_ODBC_DRIVER'] . '}';
				$l[] = 'Usuario            : ' . $this->valorConfigSeguro($cfg['RPRO9_SQLSRV_USUARIO'])
					. '  (password configurada: ' . ($pass === '' ? 'NO / no se pudo desencriptar' : 'SI, ' . strlen($pass) . ' caracteres') . ')';
			} else {
				$l[] = 'Destino Oracle     : ' . $cfg['RPRO9_ORACLE_IP'] . ':1521/RPROODS';
			}
			$l[] = 'SQL                : ' . trim(preg_replace('/\s+/', ' ', $sql));
			$l[] = 'Parametros         : ' . json_encode(array_values($params));
			$intentos = ($origenBd === 'SQLSERVER') ? $this->_intentosRpro9 : array();
			if ($origenBd !== 'SQLSERVER' || count($intentos) === 0) {
				$intentos[] = array('extension' => ($origenBd === 'SQLSERVER' ? '-' : 'oci8'), 'sqlstate' => ($origenBd === 'SQLSERVER' && stripos($mensajeGeneral, 'incompleta') !== false ? 'CONFIG' : ''), 'codigo' => '', 'mensaje' => $mensajeGeneral);
			}
			$n = 1;
			foreach ($intentos as $it) {
				$l[] = 'Intento ' . $n . '          : ' . $it['extension']
					. ' | SQLSTATE ' . ($it['sqlstate'] !== '' ? $it['sqlstate'] : '-')
					. ($it['codigo'] !== '' ? ' | codigo nativo ' . $it['codigo'] : '');
				$l[] = '  Mensaje          : ' . trim(preg_replace('/\s+/', ' ', $this->aUtf8Rpro9($it['mensaje'])));
				$l[] = '  Diagnostico      : ' . $this->diagnosticoRpro9($it['sqlstate'], $it['mensaje']);
				$n++;
			}
			$l[] = $sep;
			$this->escribe_log("Rpro9", "\r\n" . implode("\r\n", $l));
		} catch (Exception $e) {
			$this->escribe_log("Rpro9", "ERROR RPRO9 ref " . $ref . ": " . $mensajeGeneral . " (no se pudo armar el detalle: " . $e->getMessage() . ")");
		}
		return $ref;
	}

	// Deja las filas de SQL Server con el mismo formato que entrega OCI:
	// claves en MAYUSCULA y valores como string, sin ceros decimales de relleno (12990.0000 -> 12990)
	private function normalizarFilasSqlServer($rows) {
		$salida = array();
		foreach ($rows as $row) {
			$fila = array();
			foreach ($row as $k => $v) {
				if ($v !== null) {
					$v = (string)$v;
					if ($v !== '' && !preg_match('//u', $v)) {
						$conv = function_exists('iconv') ? @iconv('Windows-1252', 'UTF-8//IGNORE', $v) : false;
						if ($conv === false && function_exists('mb_convert_encoding')) {
							$conv = @mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
						}
						if ($conv !== false && $conv !== null) {
							$v = $conv;
						}
					}
					if (preg_match('/^-?[0-9]*\.[0-9]+$/', $v)) {
						$v = rtrim(rtrim($v, '0'), '.');
						if ($v === '' || $v === '-') {
							$v = '0';
						}
					}
				}
				$fila[strtoupper($k)] = $v;
			}
			$salida[] = $fila;
		}
		return $salida;
	}

	// Ejecuta una consulta en RPro9 segun RPRO9_ORIGEN.
	//   $sqlOracle     : SQL Oracle original (sin cambios respecto a la version anterior)
	//   $sqlSqlServer  : version T-SQL parametrizada con ?
	//   $params        : parametros para la version SQL Server
	// Devuelve array('ok' => bool, 'rows' => array de filas asociativas, 'msg' => string)
	private function consultarRpro9($sqlOracle, $sqlSqlServer, $params = array()) {
		$cfg = $this->getConfigRpro9();

		if ($cfg['RPRO9_ORIGEN'] === 'SQLSERVER') {
			try {
				$rows = $this->ejecutarSqlServerRpro9($sqlSqlServer, $params);
				return array('ok' => true, 'rows' => $this->normalizarFilasSqlServer($rows), 'msg' => '');
			} catch (Exception $e) {
				$ref = $this->registrarErrorRpro9('SQLSERVER', $sqlSqlServer, $params, $this->aUtf8Rpro9($e->getMessage()));
				return array('ok' => false, 'rows' => array(), 'msg' => 'Error SQL Server RPro9: ' . $this->aUtf8Rpro9($e->getMessage()) . ' (ref ' . $ref . ', ver api-arpis/Logs/' . date('Ymd') . '_Rpro9.log)');
			}
		}

		$conn = $this->conectarDBOracleRpro9($cfg['RPRO9_ORACLE_IP']);
		if (!$conn) {
			$e = oci_error();
			$msg = 'No se pudo conectar a Oracle RPro9' . (is_array($e) ? ': ' . $e['message'] : '');
			$this->registrarErrorRpro9('ORACLE', $sqlOracle, array(), $msg);
			return array('ok' => false, 'rows' => array(), 'msg' => $msg);
		}
		$stid = oci_parse($conn, $sqlOracle);
		$r = oci_execute($stid);
		if (!$r) {
			$e = oci_error($stid);
			$this->registrarErrorRpro9('ORACLE', $sqlOracle, array(), $e['message']);
			return array('ok' => false, 'rows' => array(), 'msg' => $e['message']);
		}
		$rows = array();
		oci_fetch_all($stid, $rows, null, null, OCI_FETCHSTATEMENT_BY_ROW);
		return array('ok' => true, 'rows' => $rows, 'msg' => '');
	}
	// ================================= FIN RPRO9 =========================================


	private function devolverError($id) 
	{  
		$errores = array
		(  
			array('estado' => "error", "msg" => "petición no encontrada"),  
			array('estado' => "error", "msg" => "petición no aceptada"),  
			array('estado' => "error", "msg" => "petición sin contenido"),
			array('estado' => "error", "msg" => "Coordenadas no coinciden"),
			array('estado' => "error", "msg" => "Documento no fue encontrado"),
			array('estado' => "error", "msg" => "No se puede volver a inyectar un documento que ya se encuentra en Prism"),
			array('estado' => "error", "msg" => "El documento no posee items activos"),
			array('estado' => "error", "msg" => "No se encontro el documento con los filtros ingresados")
		);  
		return $errores[$id];  
	}
	public function procesarLLamada() 
	{  
		if (isset($_REQUEST['url'])) 
		{  
			//si por ejemplo pasamos explode('/','////controller///method////args///') el resultado es un array con elem vacios;
			//Array ( [0] => [1] => [2] => [3] => [4] => controller [5] => [6] => [7] => method [8] => [9] => [10] => [11] => args [12] => [13] => [14] => )
			$url = explode('/', trim($_REQUEST['url'])); 
			//con array_filter() filtramos elementos de un array pasando función callback, que es opcional.
			//si no le pasamos función callback, los elementos false o vacios del array serán borrados 
			//por lo tanto la entre la anterior función (explode) y esta eliminamos los '/' sobrantes de la URL
			$url = array_filter($url);  
			$this->_metodo = strtolower(array_shift($url));  
			$this->_argumentos = $url;  
			$func = $this->_metodo; 
			
			if ((int) method_exists($this, $func) > 0) 
			{  
				if (count($this->_argumentos) > 0) 
				{  
					call_user_func_array(array($this, $this->_metodo), $this->_argumentos);  
				} 
				else 
				{//si no lo llamamos sin argumentos, al metodo del controlador  
					call_user_func(array($this, $this->_metodo));  
				}  
			}  
			else 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(0)), 404);  
			}
		} {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(0)), 404); 
		}		
		 
	}
	private function convertirJson($data) 
	{  
		return json_encode($data);  
	} 
	private function getCoordenadas() 
	{  	
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$dia_de_la_semana = date('N');

				$json =$_REQUEST['json'];
				$tienda =$_REQUEST['tienda'];
				$opcion =$_REQUEST['opcion'];
				$where = null;
				$array =json_decode($json, true);
				$contador = 0;
				foreach($array as $key => $val) {
					/*Para evitar que un usuario que no sepa la logica d elas coordenada obtenga una foto de la tarjeta se aplica el siguiente criterio
					en la primera coordena se le solicita al usuario que transforme en numero el dia de la semana donde 1 representa el lunes y 7 representa el domingo
					entonces si en la tarjeta impresa la coordenada es 20 y el dia es Lunes el usuario debera ingresar como primera coordena el 21
					el algoritomo de valicacion restara el dia de la semana para poder compararlo con el de la coordenada que se encuentra en la BBDD
					*/
					$contador = $contador + 1;
					if($contador == 1){
						$val = $val - $dia_de_la_semana;
					}	
					
					$where = $where."t.$key = $val AND ";
				}
				$where = substr($where,0,-4);
				
				$where = $where." AND t.ACTIVO = 'S'";
				$where = $where." AND p.ID_TARJETA = t.ID_TARJETA";
				$where = $where." AND (p.TIENDA = '$tienda' or p.TIENDA = '0' or 'A'='A$tienda')";
				$where = $where." AND p.ID_ACCION = '$opcion'";
				$where = $where." AND p.ACTIVO = 'S'";
				$where = $where." AND p.ID_ACCION = a.ID_ACCION";
				$where = $where." AND a.ACTIVO = 'S'";
				$where = $where." AND p.ID_USUARIO = u.ID_USUARIO";
				$where = $where." AND u.ACTIVO = 'S'";
				$where = $where." AND ROWNUM <= 1";

				
				$conn = $this->conectarDBOracle();
				try {
					
					$stid = oci_parse($conn, 	"SELECT count(*) estado, 
												CASE 
													WHEN count(*) > 0 THEN 'Coordenadas correctas' 
													ELSE 'Error en coordenadas' 
												END msg,
												u.ID_USUARIO, 
												u.NOMBRE AS nombre_usuario_tarjeta, 
												a.ID_ACCION
												FROM REPORTUSER.TC_TARJETA t, REPORTUSER.TC_PERMISO p,REPORTUSER.TC_ACCION a,REPORTUSER.TC_USUARIO u
												WHERE (".$where.") 
												OR ('S' IN (SELECT nvl(PHONE1,'N') FROM RPS.STORE WHERE STORE_NO = '$tienda'))
												GROUP BY 
													u.ID_USUARIO, u.NOMBRE, a.ID_ACCION				
												");	
					$r = oci_execute($stid);
					if (!$r) {
						$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
					}
					$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
					if($nrows  > 0)
					{
					   $this->mostrarRespuesta($this->convertirJson($res), 200); 
					}
					else
					{
						$this->mostrarRespuesta($this->convertirJson($this->devolverError(3)), 200); 		
					}
					
				} catch (Exception $e) {
					
				}	
							
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}		
		}		
	}  	
	
	private function getCoordenadasComun() 
	{  	
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$dia_de_la_semana = date('N');

				$json =$_REQUEST['json'];
				$tienda =$_REQUEST['tienda'];
				$opcion =$_REQUEST['opcion'];
				$where = null;
				$array =json_decode($json, true);
				$contador = 0;
				foreach($array as $key => $val) {
					/*Para evitar que un usuario que no sepa la logica d elas coordenada obtenga una foto de la tarjeta se aplica el siguiente criterio
					en la primera coordena se le solicita al usuario que transforme en numero el dia de la semana donde 1 representa el lunes y 7 representa el domingo
					entonces si en la tarjeta impresa la coordenada es 20 y el dia es Lunes el usuario debera ingresar como primera coordena el 21
					el algoritomo de valicacion restara el dia de la semana para poder compararlo con el de la coordenada que se encuentra en la BBDD
					*/
					$contador = $contador + 1;
					if($contador == 1){
						$val = $val - $dia_de_la_semana;
					}	
					
					$where = $where."t.$key = $val AND ";
				}
				$where = substr($where,0,-4);
				
				$where = $where." AND t.ACTIVO = 'S'";
				$where = $where." AND p.ID_TARJETA = t.ID_TARJETA";
				$where = $where." AND (p.TIENDA = '$tienda' or p.TIENDA = '0' or 'A'='A$tienda')";
				$where = $where." AND p.ID_ACCION = '$opcion'";
				$where = $where." AND p.ACTIVO = 'S'";
				$where = $where." AND p.ID_ACCION = a.ID_ACCION";
				$where = $where." AND a.ACTIVO = 'S'";
				$where = $where." AND p.ID_USUARIO = u.ID_USUARIO";
				$where = $where." AND u.ACTIVO = 'S'";
				$where = $where." AND ROWNUM <= 1";

				
				$conn = $this->conectarDBOracle();
				try {
					
					$stid = oci_parse($conn, 	"SELECT count(*) estado, 
												CASE 
													WHEN count(*) > 0 THEN 'Coordenadas correctas' 
													ELSE 'Error en coordenadas' 
												END msg,
												u.ID_USUARIO, 
												u.NOMBRE AS nombre_usuario_tarjeta, 
												a.ID_ACCION
												FROM REPORTUSER.TC_TARJETA t, REPORTUSER.TC_PERMISO p,REPORTUSER.TC_ACCION a,REPORTUSER.TC_USUARIO u
												WHERE (".$where.") 
												OR ('S' IN (SELECT nvl(PHONE1,'N') FROM RPS.STORE WHERE STORE_NO = '$tienda'))
												GROUP BY 
													u.ID_USUARIO, u.NOMBRE, a.ID_ACCION				
												");	
					$r = oci_execute($stid);
					if (!$r) {
						$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
					}
					$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
					if($nrows  > 0)
					{
					   $this->mostrarRespuesta($this->convertirJson($res), 200); 
					}
					else
					{
						$this->mostrarRespuesta($this->convertirJson($this->devolverError(3)), 200); 		
					}
					
				} catch (Exception $e) {
					
				}	
							
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}		
		}		
	}  	
	
	
	private function getDirTiendas() 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select controller_no store_no ,controller_name nombre,address direccion
										from RPS.controller
										where address is not null ");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
			   $this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(3)), 200); 		
			}
			
		} catch (Exception $e) {
			
		}			
	} 

private function getTypeSids(){
		try {
			
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT email.sid emlTypeSid, address.sid adrTypeSid, phone.sid phnTypeSid FROM rps.SUBSIDIARY sbs left join rps.EMAIL_TYPE email  on  EMAIL.SBS_SID = sbs.SID left join rps.ADDRESS_TYPE address  on ADDRESS.SBS_SID = sbs.SID left join rps.PHONE_TYPE phone on phone.SBS_SID = sbs.SID WHERE sbs.SBS_NO = 5 FETCH FIRST 1 ROW ONLY");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}

			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}	
	}

private function getEmailsExistentes(){
		try {
			$email = "'".$_GET['email']."'";
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "  select CUST_SID
			from RPS.CUSTOMER_EMAIL 
			where EMAIL_ADDRESS like ".$email."");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$url = "/prism.shtml#/register/pos/docs/" . $sid . "/new";
				header("Location: $url");
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}			
	}
	
	
	private function getCabVenta() 
	{  	
		try {
			if (isset($_REQUEST['numdocumento'])) 
			{
				$numdocumento =$_REQUEST['numdocumento'];
				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	SELECT FOLIO,to_char(FECHA,'yyyy-mm-dd')||'T09:00:00.000-04:00' FECHA,PAYMENT,DOCUMENTO
											FROM REPORTUSER.HIST_VENTAS_V1
											WHERE FOLIO = '$numdocumento' 
											AND ROWNUM = 1 ");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
				   $stid2 = oci_parse($conn, "	SELECT 'S' EXISTE
												FROM RPS.DOCUMENT 
												WHERE TRACKING_NO = '$numdocumento' 
												AND ROWNUM = 1 ");
				   
				   $r2 = oci_execute($stid2);
					if (!$r2) {
						$e = oci_error($stid2);  // Para errores de oci_execute, pase el gestor de sentencia
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
					}
					$nrows2 = oci_fetch_all($stid2, $res2, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				    
					if($nrows2  > 0)
					{
						$this->mostrarRespuesta($this->convertirJson($this->devolverError(5)), 200); 	
					}
					else
					{
						$this->mostrarRespuesta($this->convertirJson($res), 200); 
					}
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(4)), 200); 		
				}		
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			
		}			
	}

	
	
	private function getDetVenta() 
	{  	
		try {
			if (isset($_REQUEST['numdocumento'])) 
			{
				$numdocumento =$_REQUEST['numdocumento'];
				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	SELECT V.FOLIO,V.SKU,V.ITEMPRICE,V.IVA,I.SID,V.QTY
											FROM REPORTUSER.HIST_VENTAS_V1 V, RPS.INVN_SBS_ITEM I
											WHERE V.FOLIO = '$numdocumento' 
											AND I.ALU = V.SKU
											");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta($this->convertirJson($res), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			
		}			
	} 
	
	
	
	private function getEfectivo() 
	{  	
		try {
			if (isset($_REQUEST['sid'])) 
			{
				$sid =$_REQUEST['sid'];
				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select  NVL(sum(amount) -max(z.drawer_leave_amount),0) efectivo
											from RPS.zout_control z, RPS.drawer_event de,RPS.drawer_event_currency dec 
											where z.sid = '$sid'
											and de.sid = z.close_drawer_event_sid
											and dec.drawer_event_sid = de.sid
											and dec.tender_type = 0
											");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta($this->convertirJson($res), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			
		}			
	} 
	
	private function ipTienda($store_sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select controller_name nombre,address direccion
										from RPS.controller
										where address is not null 
										and STORE_SID = '$store_sid' ");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				return "";	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
			   return $this->convertirJson($res); 
			}
			else
			{
				return "";		
			}
			
		} catch (Exception $e) {
			return "";
		}			
	} 
	

	
	private function getCierraVenta() 
	{  	
		try {
			if (isset($_REQUEST['numdocumento'])) 
			{
				$numdocumento =$_REQUEST['numdocumento'];
				$store_sid = $_REQUEST['store_sid'];
				$json_tienda = $this->ipTienda($store_sid);

				if($json_tienda != ""){
					$obj_json = json_decode($json_tienda, true);
					$obj_json2 = $obj_json[0];
					$ip = $obj_json2["DIRECCION"];
				}else{
					$ip = "127.0.0.1";
				}		
				
				$conn = $this->conectarDBOracleCms($ip);
				$stid = oci_parse($conn, "	UPDATE RPS.DOCUMENT
											SET STATUS = 4,
												DOC_NO = FISCAL_DOC_NO,
												TRACKING_NO = FISCAL_DOC_NO,
												INVC_POST_DATE = CREATED_DATETIME,
												MODIFIED_DATETIME = CURRENT_TIMESTAMP+ (24/3600) ,
												TENDER_TYPE = 0
											WHERE FISCAL_DOC_NO = '$numdocumento' 
											AND STATUS = 3
											AND ORIGIN_APPLICATION = 'HISTORICO'
											");
		
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}else {
						$stid = oci_parse($conn, "	UPDATE RPS.DOCUMENT_ITEM
													SET DIP_PRICE = PRICE,
														DIP_TAX_AMT = TAX_AMT
													WHERE DOC_SID IN (SELECT SID FROM RPS.DOCUMENT
																	WHERE FISCAL_DOC_NO = '$numdocumento' 
																	AND STATUS = 4
																	AND ORIGIN_APPLICATION = 'HISTORICO')
											    ");

						$r = oci_execute($stid);
					
						if (!$r) {
							$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
						}else {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200); 
						}
					}	
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			
		}			
	} 
	
	
	private function getTokenCupones()
	{
		// LLama a las configuraciones del token 
		$login = $this->getConfiguracionPromotion('PROMOTION_LOGIN');
		$data_url = json_decode($login, true);
		$credential = $this->getConfiguracionPromotion('PROMOTION_CREDENTIAL');
		$data_credential = json_decode($credential, true);
		/* */
		$curl = curl_init();

		curl_setopt_array($curl, [
		CURLOPT_URL => $data_url[0]['VALOR'],
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_ENCODING => "",
		CURLOPT_MAXREDIRS => 10,
		CURLOPT_TIMEOUT => 30,
		CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
		CURLOPT_SSL_VERIFYPEER => false,
		CURLOPT_CUSTOMREQUEST => "POST",
		CURLOPT_POSTFIELDS => "grant_type=client_credentials",
		CURLOPT_HTTPHEADER => [
		"Authorization: Basic ".$data_credential[0]['VALOR'],
		"Content-Type: application/x-www-form-urlencoded",
		],
		]);

		$response = curl_exec($curl);
		$err = curl_error($curl);

		curl_close($curl);

		if ($err) {
		  return "";
		} else {
		  return $response;
		}

	}	

	
	
private function getDescuentoFuncCloudPromoReintento($url, $stringJson){
					
	$token = $this->getTokenCupones();
	$tokenJson =json_decode($token, true);
	$access_token = $tokenJson['access_token'];
	$token_type = $tokenJson['token_type'];
	
	$curl = curl_init();

	curl_setopt_array($curl, [
	CURLOPT_URL => $url ,
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_ENCODING => "",
	CURLOPT_MAXREDIRS => 10,
	CURLOPT_TIMEOUT => 30,
	CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
	CURLOPT_SSL_VERIFYPEER => false,
	CURLOPT_CUSTOMREQUEST => "POST",
	CURLOPT_POSTFIELDS => $stringJson,
	CURLOPT_HTTPHEADER => [
	"Authorization: $token_type $access_token",
	"Content-Type: application/json",
	],
	]);

	$response = curl_exec($curl);
	
	$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

	$err = curl_error($curl);
	curl_close($curl);
	
	$msg_data = json_decode($response, true);
	
	//formato para status 400, 401, 500
	$mensaje = $msg_data['mensaje'];
	$detalles = $msg_data['detalles'];
	
	$status_codes_error = [400, 401];
		
					
	if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Timeout'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
	}elseif ($http_status_code == 0) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Error de conexión. Por favor intente nuevamente. En caso de persistir comuníquese con soporte.'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
	}
	else{
		if (in_array($http_status_code, $status_codes_error)) {
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => $detalles[0]
			);

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		} else if ($http_status_code == 202){

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
		}else{
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
			);
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		}
	}
								
}
private function getDescuentoFuncCloudPromo() 
{  	
	try {
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$stringJson =$_REQUEST['json'];
				$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/consulta/validez/PE" ;

				$token = $this->getTokenCupones();
				$tokenJson =json_decode($token, true);
				$access_token = $tokenJson['access_token'];
				$token_type = $tokenJson['token_type'];
				
				$curl = curl_init();

				curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $stringJson,
				CURLOPT_HTTPHEADER => [
				"Authorization: $token_type $access_token",
				"Content-Type: application/json",
				],
				]);

				$response = curl_exec($curl);
				
				$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				$err = curl_error($curl);
				curl_close($curl);
				
				$msg_data = json_decode($response, true);
				
				//formato para status 400, 401, 500
				$mensaje = $msg_data['mensaje'];
				$detalles = $msg_data['detalles'];
				
				$status_codes_error = [400, 401];
					
								
				if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Timeout'
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
				}elseif ($http_status_code == 0) {    
					$this->getDescuentoFuncCloudPromoReintento($url, $stringJson);
				}
				else{
					if (in_array($http_status_code, $status_codes_error)) {
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $detalles[0]
						);

						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					} else if ($http_status_code == 202){
			
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
					}else{
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'.$http_status_code
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					}
				}
				
			}else{
				//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => $this->devolverError(2)
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
			}		
		}
	} catch (Exception $e) {
		//$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
		
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Error no controlado. Comuníquese con Soporte.'.$http_status_code
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
	}	
} 
	
private function getConsumeCloudPromoReintento($url, $stringJson){
	$token = $this->getTokenCupones();
	$tokenJson =json_decode($token, true);
	$access_token = $tokenJson['access_token'];
	$token_type = $tokenJson['token_type'];

	$curl = curl_init();

	curl_setopt_array($curl, [
	CURLOPT_URL => $url ,
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_ENCODING => "",
	CURLOPT_MAXREDIRS => 10,
	CURLOPT_TIMEOUT => 30,
	CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
	CURLOPT_SSL_VERIFYPEER => false,
	CURLOPT_CUSTOMREQUEST => "POST",
	CURLOPT_POSTFIELDS => $stringJson,
	CURLOPT_HTTPHEADER => [
	"Authorization: $token_type $access_token",
	"Content-Type: application/json",
	],
	]);

	$response = curl_exec($curl);
	$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

	$err = curl_error($curl);
	curl_close($curl);
	
	$msg_data = json_decode($response, true);
	$mensaje = $msg_data['mensaje'];
	$detalles = $msg_data['detalles'];
	$status_codes_error = [400, 401, 500];

	if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Timeout'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
    }elseif ($http_status_code == 0) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Error de conexión. Por favor intente nuevamente. En caso de persistir comuníquese con soporte.'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
	}
	else{
		if (in_array($http_status_code, $status_codes_error)) {
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => $detalles[0]
			);

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		} else if ($http_status_code == 202){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
		}else{
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
			);
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		}
	}
}
private function getConsumeCloudPromo() 
{  	
	try {
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$stringJson =$_REQUEST['json'];
				$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/utilizacion/PE";

				$token = $this->getTokenCupones();
				$tokenJson =json_decode($token, true);
				$access_token = $tokenJson['access_token'];
				$token_type = $tokenJson['token_type'];
				
				$curl = curl_init();

				curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $stringJson,
				CURLOPT_HTTPHEADER => [
				"Authorization: $token_type $access_token",
				"Content-Type: application/json",
				],
				]);

				$response = curl_exec($curl);
				$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				$err = curl_error($curl);
				curl_close($curl);
				
				$msg_data = json_decode($response, true);
				$mensaje = $msg_data['mensaje'];
				$detalles = $msg_data['detalles'];
				$status_codes_error = [400, 401, 500];
		
				if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Timeout'
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
				}elseif ($http_status_code == 0) {    
					$this->getConsumeCloudPromoReintento($url, $stringJson);
				}
				else{
				
					if (in_array($http_status_code, $status_codes_error)) {
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $detalles[0]
						);

						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					} else if ($http_status_code == 202){
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
					}else{
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					}
				}
			}else{
				//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => $this->devolverError(2)
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
			}		
		}
	} catch (Exception $e) {
		//$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
		
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200);
	}	
} 
	
private function getReversaCloudPromoReintento($url, $stringJson){
	$token = $this->getTokenCupones();
	$tokenJson =json_decode($token, true);
	$access_token = $tokenJson['access_token'];
	$token_type = $tokenJson['token_type'];

	$curl = curl_init();

	curl_setopt_array($curl, [
	CURLOPT_URL => $url ,
	CURLOPT_RETURNTRANSFER => true,
	CURLOPT_ENCODING => "",
	CURLOPT_MAXREDIRS => 10,
	CURLOPT_TIMEOUT => 30,
	CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
	CURLOPT_SSL_VERIFYPEER => false,
	CURLOPT_CUSTOMREQUEST => "POST",
	CURLOPT_POSTFIELDS => $stringJson,
	CURLOPT_HTTPHEADER => [
	"Authorization: $token_type $access_token",
	"Content-Type: application/json",
	],
	]);

	$response = curl_exec($curl);
	
	$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

	$err = curl_error($curl);
	curl_close($curl);
	
	$msg_data = json_decode($response, true);
	$mensaje = $msg_data['mensaje'];
	$detalles = $msg_data['detalles'];
	$status_codes_error = [400, 401, 500];
	
	//$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($response))), 200); 						

		
	if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Timeout'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
    }elseif ($http_status_code == 0) {         
		$estadoMensaje = array(
			'estado' => 'NOK',
			'mensaje' => 'Error de conexión. Por favor intente nuevamente. En caso de persistir comuníquese con soporte.'
		);
		
		$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
	}
	else{
		
		
		if (in_array($http_status_code, $status_codes_error)) {
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => $detalles[0]
			);

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		} else if ($http_status_code == 202){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
		}else{
			$estadoMensaje = array(
				'estado' => 'NOK',
				'mensaje' => 'Error no controlado. Comuníquese con Soporte.'

			);
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		}
	}
} 
private function getReversaCloudPromo() 
{  	
	try {
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$stringJson =$_REQUEST['json'];
				$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/utilizacion/PE" ;

				$token = $this->getTokenCupones();
				$tokenJson =json_decode($token, true);
				$access_token = $tokenJson['access_token'];
				$token_type = $tokenJson['token_type'];
				
				$curl = curl_init();

				curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $stringJson,
				CURLOPT_HTTPHEADER => [
				"Authorization: $token_type $access_token",
				"Content-Type: application/json",
				],
				]);

				$response = curl_exec($curl);
				
				$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				$err = curl_error($curl);
				curl_close($curl);
				
				$msg_data = json_decode($response, true);
				$mensaje = $msg_data['mensaje'];
				$detalles = $msg_data['detalles'];
				$status_codes_error = [400, 401, 500];
				
				//$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($response))), 200); 						

					
				if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Timeout'
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
				}elseif ($http_status_code == 0) {    
					$this->getReversaCloudPromoReintento($url, $stringJson);
				}
				else{
					
					
					if (in_array($http_status_code, $status_codes_error)) {
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $detalles[0]
						);

						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					} else if ($http_status_code == 202){
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
					}else{
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'

						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					}
				}
			}else{
					//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => $this->devolverError(2)
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
			}		
		}
	} catch (Exception $e) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e)), 200); 
	
				$estadoMensaje = array(
					'estado' => 'NOK',
					'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
				);
				
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200);
	}	
} 

private function getReversaCloudPromoNoFunc() 
{  	
	try {
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['json'])) 
			{
				$stringJson =$_REQUEST['json'];
				$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/utilizacion/no-funcionario/PE" ;

				$token = $this->getTokenCupones();
				$tokenJson =json_decode($token, true);
				$access_token = $tokenJson['access_token'];
				$token_type = $tokenJson['token_type'];
				
				$curl = curl_init();

				curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $stringJson,
				CURLOPT_HTTPHEADER => [
				"Authorization: $token_type $access_token",
				"Content-Type: application/json",
				],
				]);

				$response = curl_exec($curl);
				
				$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				$err = curl_error($curl);
				curl_close($curl);
				
				$msg_data = json_decode($response, true);
				$mensaje = $msg_data['mensaje'];
				$detalles = $msg_data['detalles'];
				$status_codes_error = [400, 401, 500];
				
				//$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($response))), 200); 						

					
				if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => 'Timeout'
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
				}elseif ($http_status_code == 0) {    
					$this->getReversaCloudPromoReintento($url, $stringJson);
				}
				else{
					
					
					if (in_array($http_status_code, $status_codes_error)) {
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $detalles[0]
						);

						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					} else if ($http_status_code == 202){
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
					}else{
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'

						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
					}
				}
			}else{
					//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				
					$estadoMensaje = array(
						'estado' => 'NOK',
						'mensaje' => $this->devolverError(2)
					);
					
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
			}		
		}
	} catch (Exception $e) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e)), 200); 
	
				$estadoMensaje = array(
					'estado' => 'NOK',
					'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
				);
				
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200);
	}	
} 
	
				

	private function getMarcas() 
	{  	
		try {
			if (isset($_REQUEST['store_sid'])) 
			{
				$store_sid = $_REQUEST['store_sid'];

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	SELECT DISTINCT(A.DESCRIPTION3) FROM RPS.INVN_SBS_ITEM A
											INNER JOIN RPS.STORE S ON S.SBS_SID = A.SBS_SID
											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta($this->convertirJson($res), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			
		}			
	} 

	private function getFamilias() 
	{  	
		try {
			if (isset($_REQUEST['marca'])) 
			{
				$marca =$_REQUEST['marca'];
				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	SELECT DISTINCT(a.DESCRIPTION4) FROM RPS.INVN_SBS_ITEM a
											INNER JOIN RPS.STORE s ON s.SBS_SID = a.SBS_SID
											WHERE DESCRIPTION3 = '$marca'
											");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta($this->convertirJson($res), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		}			
	} 	

	private function getZOutConfigTienda() 
	{  	
		try {
	
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	SELECT * FROM 
											(
												SELECT * FROM REPORTUSER.ARPIS_TP_ZOUT_CONFIG
												ORDER BY FECHA_MODIFICACION DESC
											)
											WHERE ROWNUM = 1 ");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
			}		
			
			
		} catch (Exception $e) {
			
		}			
	} 
	
	private function getZOutSalesAmount() 
	{  	

			
		try {
			if (isset($_REQUEST['store_sid']) && isset($_REQUEST['zout_sid'])) 
			{
				$store_sid =$_REQUEST['store_sid'];
				$zout_sid =$_REQUEST['zout_sid'];
				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, " SELECT 
											NVL((
												SELECT SUM(t.amount)
												FROM RPS.TENDER t
												JOIN rps.DOCUMENT d ON t.DOC_SID = d.SID
												JOIN RPS.ZOUT_CONTROL zc ON zc.STORE_SID = d.STORE_SID
												WHERE zc.sid = $zout_sid
												  AND d.STORE_SID = $store_sid
												  AND d.ORIGIN_APPLICATION = 'RProPrismWeb'
												  AND d.status = 4
												  AND t.TENDER_TYPE = 0
												  AND d.created_datetime BETWEEN zc.PERIOD_BEGIN AND SYSDATE
											), 0)
											-
											NVL((
												SELECT SUM(de.currency_total)
												FROM rps.drawer_event de
												JOIN RPS.ZOUT_CONTROL zc ON 1=1
												WHERE de.event_type = 6
												  AND de.status = 2
												  AND de.active = 1
												  AND zc.sid = $zout_sid
												  AND de.event_datetime BETWEEN zc.PERIOD_BEGIN AND SYSDATE
											), 0) AS diferencia
										FROM dual");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta($this->convertirJson($res), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		
					
			}else{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
		} catch (Exception $e) {
				
		}		
					
	}
	
	private function transmisionPromosProcedure() 
	{  	
			
		try {
			
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "CALL REPORTUSER.ARPIS_SYNC_RAPPIDSALE_PROMOS()");
						
			// Sólo en caso de que el procedimiento tenga parametros (:value1, :value2, :value3)
			// oci_bind_by_name($statement, ':value1', $value1);
			// oci_bind_by_name($statement, ':value2', $value2);
			// oci_bind_by_name($statement, ':value3', $value3);						
			
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			
			
			$this->mostrarRespuesta("Procedimiento de almacenado ARPIS_SYNC_RAPPIDSALE_PROMOS ejecutado correctamente", 200);
	
		} catch (Exception $e) {
				
		}		
					
	}
	
	
	private function getVerificaPrecios() 
	{  	
		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
			}else{
				if (isset($_REQUEST['json'])) 
				{
					$milliseconds = floor(microtime(true) * 1000);
					$stringJson =$_REQUEST['json'];
					$objetoJson =json_decode($stringJson, true);
					$session = $objetoJson['session'];
					$sid = $objetoJson['sid'];
					$items = $objetoJson['items'];
					
					$mensaje = '[
									{
										"sid": "'.$milliseconds.'",
										"subsidiary_uid": "673643521000116257",
										"store_uid": "664180604000134881",
										"original_store_uid": "664180604000134881",
										"tracking_number": "",
										"fiscal_document_number": 0,
										"pos_flag1": "39 BOLETA ELECT",
										"origin_application": "TEMP",
										"so_cancel_flag": false,
										"receipt_type": 0
									}
								]';
													
					$url = "http://10.30.64.139/v1/rest/document";
					
					
					
					$curl = curl_init();

					curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $mensaje,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $session",
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json,version=2"
					],
					]);

					$response = curl_exec($curl);
					$err = curl_error($curl);

					curl_close($curl);

					if ($err) {
					  $this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
					} else {
						foreach ($items as &$item) {
							$parts = explode('|', $item);
							$mensajeItem = '[
											{
												"origin_application": "TEMP",
												"fulfill_store_sid": "664180604000134881",
												"document_sid": "'.$milliseconds.'",
												"invn_sbs_item_sid":"'.$parts[0].'",
												"kit_type": 0,
												"item_type": 1,
												"quantity": '.$parts[1].'
											}
										]';
													
							$url2 = 'http://10.30.64.139/v1/rest/document/'.$milliseconds.'/item';
							
							
							
							$curl2 = curl_init();

							curl_setopt_array($curl2, [
							CURLOPT_URL => $url2,
							CURLOPT_RETURNTRANSFER => true,
							CURLOPT_ENCODING => "",
							CURLOPT_MAXREDIRS => 10,
							CURLOPT_TIMEOUT => 30,
							CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
							CURLOPT_SSL_VERIFYPEER => false,
							CURLOPT_CUSTOMREQUEST => "POST",
							CURLOPT_POSTFIELDS => $mensajeItem,
							CURLOPT_HTTPHEADER => [
							"Auth-Session: $session",
							"Content-Type: application/json; charset=UTF-8",
							"Accept: application/json,version=2"
							],
							]);

							$response2 = curl_exec($curl2);
							$err2 = curl_error($curl2);

							curl_close($curl2);
						}
							
						try {
							$conn = $this->conectarDBOracle();
							$stid = oci_parse($conn, "	update RPS.document_item T
														set (T.PRICE,T.TAX_AMT, T.DISC_PERC,T.DISC_AMT,T.DISCOUNT_REASON,T.DIP_PRICE,T.DIP_DISC_AMT) 
														= (select floor(T2.PRICE/10)*10, floor(T2.TAX_AMT/10)*10, T2.DISC_PERC,floor(T2.DISC_AMT/10)*10,T2.DISCOUNT_REASON,floor(T2.DIP_PRICE/10)*10,floor(T2.DIP_DISC_AMT/10)*10
																	 from RPS.document_item T2
																	 where T2.DOC_SID = $milliseconds
																	 and T2.ALU = T.ALU)
														where T.DOC_SID = $sid
														and T.ITEM_TYPE = 1
													");
					
							$r = oci_execute($stid);
							if (!$r) {
							
								$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
							}else {
									$url2 = 'http://10.30.64.139/v1/rest/document/'.$milliseconds;
							
							
							
									$curl2 = curl_init();

									curl_setopt_array($curl2, [
									CURLOPT_URL => $url2,
									CURLOPT_RETURNTRANSFER => true,
									CURLOPT_ENCODING => "",
									CURLOPT_MAXREDIRS => 10,
									CURLOPT_TIMEOUT => 30,
									CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
									CURLOPT_SSL_VERIFYPEER => false,
									CURLOPT_CUSTOMREQUEST => "DELETE",
									CURLOPT_HTTPHEADER => [
									"Auth-Session: $session",
									"Content-Type: application/json; charset=UTF-8",
									"Accept: application/json,version=2"
									],
									]);

									$response2 = curl_exec($curl2);
									$err2 = curl_error($curl2);

									curl_close($curl2);
								
										
								
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200); 
							}
							

						} catch (Exception $e) {
								$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
						}

					}
				}else{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				}		
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
		}	
	}
	
	private function getDocumentoRPro9() 
	{  	
		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				return $this->convertirJson($this->devolverError(1));  
			}else{

					$tipoDoc = $_REQUEST['TipoDocOrig'];
					$Folio = $_REQUEST['FolioFactOrg'];
					$Fecha = $_REQUEST['strFechaFactura'];
					$Tienda = $_REQUEST['Tienda'];

					$parts = explode("-", $Folio, 2); // El tercer parámetro '2' asegura que solo se divida en 2 partes

					$parteIzquierda = isset($parts[0]) ? $parts[0] : '';
					$parteDerecha   = isset($parts[1]) ? $parts[1] : '';
					$Cust_fld = $parteIzquierda;

					$Folio2 = $parteDerecha;
					
					$sqlCabOracle = "SELECT
							i.invc_sid AS SID_DOC,
							i.fiscal_doc_id AS NUM_DOC,
							TO_CHAR(i.post_date, 'YYYY-MM-DD') AS FECHA_REFERENCIA,
							i.cust_fld || '-' || i.fiscal_doc_id AS DOC_REFERENCIA,
							v.udf_1 AS POS_FLAG,
							CASE
								WHEN UPPER(v.udf_1) LIKE '%BOLETA%' THEN '03'
								WHEN UPPER(v.udf_1) LIKE '%FACTURA%' THEN '01'
								ELSE NULL
							END AS TIPO_DOCUMENTO
						FROM cms.invoice i
						INNER JOIN cms.invc_udf_v v
							ON v.invc_sid = i.invc_sid
						INNER JOIN cms.store s  
							ON s.sbs_no = i.sbs_no
						AND s.store_no = i.store_no
						WHERE i.sbs_no = 5
						and i.store_no = '$Tienda'
                            and i.fiscal_doc_id =  '$Folio2'
                            and i.CUST_FLD = '$Cust_fld'
                            and to_char(i.post_date,'yyyy-mm-dd') = '$Fecha'";

					$sqlCabSqlServer = "SELECT
							i.invc_sid AS SID_DOC,
							i.fiscal_doc_id AS NUM_DOC,
							CONVERT(varchar(10), i.post_date, 23) AS FECHA_REFERENCIA,
							CONCAT(i.cust_fld, '-', i.fiscal_doc_id) AS DOC_REFERENCIA,
							v.udf_1 AS POS_FLAG,
							CASE
								WHEN UPPER(v.udf_1) LIKE '%BOLETA%' THEN '03'
								WHEN UPPER(v.udf_1) LIKE '%FACTURA%' THEN '01'
								ELSE NULL
							END AS TIPO_DOCUMENTO
						FROM cms.invoice i
						INNER JOIN cms.invc_udf_v v
							ON v.invc_sid = i.invc_sid
						INNER JOIN cms.store s
							ON s.sbs_no = i.sbs_no
						AND s.store_no = i.store_no
						WHERE i.sbs_no = 5
						AND i.store_no = ?
						AND i.fiscal_doc_id = ?
						AND i.cust_fld = ?
						AND CONVERT(varchar(10), i.post_date, 23) = ?";

					$resCab = $this->consultarRpro9($sqlCabOracle, $sqlCabSqlServer, array($Tienda, $Folio2, $Cust_fld, $Fecha));
					if (!$resCab['ok']) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $resCab['msg'])), 200); 	
					}
					$res = $resCab['rows'];
					$nrows = count($res);
					if($nrows  > 0)
					{
						
						$cabecera = $this->convertirJson($res); 
						$obj_json_cab = json_decode($cabecera, true);
						$obj_json_cab2 = $obj_json_cab[0];
						$Sid_Doc = $obj_json_cab2["SID_DOC"]; 
						$Fech_Doc = $obj_json_cab2["FECH_DOC"];
						$Num_doc = $obj_json_cab2["NUM_DOC"];
						$TiendaOrig =  $obj_json_cab2["TIENDAORIG"];
						$NomTienOrig = $obj_json_cab2["NOMTIENORIG"];
						$FlagRef = $obj_json_cab2["POS_FLAG"];
						$TipoRef = $obj_json_cab2["TIPO_DOCUMENTO"];
						$FechaRef = $obj_json_cab2["FECHA_REFERENCIA"];
						$DocRef = $obj_json_cab2["DOC_REFERENCIA"];
						
					   
					   $sqlDetOracle = "	select inv.alu CODITEM
														   ,INV.DESCRIPTION1 NOMBREITEM
														  ,Round(it.price, 2) PRECIOUNITARIO
														  ,it.qty CANTIDAD
														  ,Round(it.price * it.qty, 2) TOTAL
													from cms.invoice i,cms.invc_item it, cms.invn_sbs inv 
													where i.sbs_no = 5 
													and i.store_no = $Tienda
													and i.fiscal_doc_id = '$Folio2' 
													and i.CUST_FLD = '$Cust_fld' 
													and to_char(i.post_date,'yyyy-mm-dd') = '$Fecha'
													and it.invc_sid = i.invc_sid
													and INV.ITEM_SID = IT.ITEM_SID
													
													";

					   $sqlDetSqlServer = "SELECT inv.alu AS CODITEM
														,inv.description1 AS NOMBREITEM
														,ROUND(it.price, 2) AS PRECIOUNITARIO
														,it.qty AS CANTIDAD
														,ROUND(it.price * it.qty, 2) AS TOTAL
													FROM cms.invoice i, cms.invc_item it, cms.invn_sbs inv
													WHERE i.sbs_no = 5
													AND i.store_no = ?
													AND i.fiscal_doc_id = ?
													AND i.cust_fld = ?
													AND CONVERT(varchar(10), i.post_date, 23) = ?
													AND it.invc_sid = i.invc_sid
													AND inv.item_sid = it.item_sid";

					   $resDet = $this->consultarRpro9($sqlDetOracle, $sqlDetSqlServer, array($Tienda, $Folio2, $Cust_fld, $Fecha));
						if (!$resDet['ok']) {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $resDet['msg'])), 200); 	
						}
						$res2 = $resDet['rows'];
						$nrows2 = count($res2);

						if($nrows2  > 0)
						{
							$detalleProd = "";
							$detalle_venta = $this->convertirJson($res2); 
							
							$result_json = json_decode($detalle_venta, true);
							$contador = 0;
							foreach ($result_json as $k => $producto) {

									$coditem = $producto["CODITEM"];
									$nombreitem = $producto["NOMBREITEM"];
									$preciounitario = $producto["PRECIOUNITARIO"];
									$cantidad = $producto["CANTIDAD"];
									$total = $producto["TOTAL"];
									
									if($contador  > 0){
										$detalleProd = $detalleProd.',';
										
									}	
									
									
									$detalleProd = $detalleProd.'{
																	"Sid_Doc": "'.$Sid_Doc.'",
																	"CODITEM": "'.$coditem .'",
																	"NOMBREITEM": "'.$nombreitem.'",
																	"PRECIOUNITARIO": "'.$preciounitario.'",
																	"CANTIDAD": "'.$cantidad.'",
																	"TOTAL": "'.$total.'"
																}';
																
									$contador = $contador + 1;
							}		
							
							$objetoJson = '{
								"WSESBCONSULTABOLETAPERU": {
									"CODRESULT": "00",
									"DESCRIPT": {
										"Cabecera": {
											"Sid_Doc": "'.$Sid_Doc.'", 
											"Fech_Doc": "'.$Fech_Doc.'",
											"Num_doc": "'.$Num_doc.'",
											"POS_FLAG" : "'.$FlagRef.'",
											"TIPO_DOCUMENTO" : "'.$TipoRef.'",
											"Fecha_ref" : "'.$FechaRef.'",
											"Doc_ref" : "'.$DocRef.'",
											"RUC": "",
											"Nombre": "",
											"Direccion": "",
											"TiendaOrig": "'.$TiendaOrig.'",
											"NomTienOrig": "'.$NomTienOrig.'",
											"Detalle": {
												"item": [
													'.$detalleProd .'
												]
											}
										}
									}
								}
							}';
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $objetoJson)), 200); 
						}
						else
						{
							
							
							$objetoJson = '{
								"WSESBCONSULTABOLETAPERU": {
									"CODRESULT": "00",
									"DESCRIPT": {
										"Cabecera": {
											"Sid_Doc": "'.$Sid_Doc.'", 
											"Fech_Doc": "'.$Fech_Doc.'",
											"Num_doc": "'.$Num_doc.'",
											"POS_FLAG" : "'.$FlagRef.'",
											"TIPO_DOCUMENTO" : "'.$TipoRef.'",
											"Fecha_ref" : "'.$FechaRef.'",
											"Doc_ref" : "'.$DocRef.'",
											"RUC": "",
											"Nombre": "",
											"Direccion": "",
											"TiendaOrig": "'.$TiendaOrig.'",
											"NomTienOrig": "'.$NomTienOrig.'",
											"Detalle": {
												"item": []
											}
										}
									}
								}
							}';
				
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $objetoJson)), 200); 
						}
					}
					else
					{
						$this->mostrarRespuesta($this->convertirJson($this->devolverError(7)), 200); 		
					}
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
		}	
	}
	

	private function getHuella() 
	{  	
		try {
	
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	SELECT FP, USER_SSID
										FROM reportuser.tc_fp 
										WHERE fp != 'No tiene'
							  ");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
			}		
			
			
		} catch (Exception $e) {
			
		}			
	} 
	
	private function uploadInvFiles() {
		try{
			if ($_SERVER['REQUEST_METHOD'] == 'POST') {
				$name = isset($_POST['name']) ? $_POST['name'] : 'default_name';
				$store_code = $_POST['store_code'];
				$sbs_sid = $_POST['sbs_sid'];

				$tipo = $_POST['tipo'];
				$datetime = date('Y-m-d--H-i-s');
				$baseDir = 'C:\\ProgramData\\RetailPro\\Server\\WebClient\\Inventario';
				$uploadDir = $baseDir . '\\'. $tipo . '-' . $name . '-' . $datetime;

				$conn = $this->conectarDBOracle();

				$query = "INSERT INTO RPS.PI_ARCHIVOS (SID, STORE_NO, SBS_NO) 
						VALUES (:sid_inv, (SELECT STORE_NO FROM RPS.STORE WHERE STORE_CODE = :store_code),(SELECT SBS_NO FROM RPS.SUBSIDIARY WHERE SID = :sbs_sid) )";
				$stid = oci_parse($conn, $query);

				// Asignar los valores a los parámetros
				oci_bind_by_name($stid, ':store_code', $nombre);
				oci_bind_by_name($stid, ':store_code', $store_code);
				oci_bind_by_name($stid, ':sbs_sid', $sbs_sid);

				$r = oci_execute($stid);

				// Crear directorio si no existe
				if (!is_dir($uploadDir)) {
					mkdir($uploadDir, 0777, true);
				}

				$response = [];
				foreach ($_FILES['files']['name'] as $key => $filename) {
					$tempFilePath = $_FILES['files']['tmp_name'][$key];
					$destinationFilePath = $uploadDir . '\\' . basename($filename);

					// Mueve el archivo al directorio
					if (move_uploaded_file($tempFilePath, $destinationFilePath)) {
						$response[] = "Archivo movido satisfactoriamente: " . $filename;
					} else {
						$response[] = "Error al subir archivo: " . $filename;
					}
				}

				
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				} else {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
				}

			} else {
				header('Content-Type: application/json');
				echo json_encode(["error" => "Invalid request method."]);
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function getCredentials(){
		try{
			$sid = "'".$_GET['amount']."'";
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "  select EMPL_NAME
			from RPS.EMPLOYEE 
			where SID like ".$sid."");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getEmplDefault(){
		try{
			$nombre = $_GET['nombre'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "  select sid
			from RPS.EMPLOYEE 
			where empl_name = '".$nombre."'");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function getVersionFromProxy() {
		$url = "http://127.0.0.1:8888/SmartVersion"; 
		// Initialize cURL session
		$ch = curl_init();
    
		// Set cURL options
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		
		// Execute cURL request
		$response = curl_exec($ch);
		
		// Check for errors
		if($response === false) {
			// Handle error
			$error = curl_error($ch);
			curl_close($ch);
			return "Error: " . $error;
		}
		
		// Close cURL session
		curl_close($ch);
		
		// Decode JSON response
		$jsonData = json_decode($response, true);
		
		// Check if JSON decoding was successful
		if($jsonData === null) {
			return "Error: Failed to decode JSON";
		}
		
		// Extract version from JSON data
		$version = $jsonData['version'];
		
		return $version;
	}
	
	private function sendFacturacion() {
		
		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{

				$sid =  $_GET['sid'];
				$proceso = $_GET['proceso'];

				$data = array(
					"proceso" => $proceso,
					"sid" => $sid
				);
				
				$jsonData = json_encode($data);

				$url = "http://localhost:9090/v1/procesos/facturacion";

				// Initialize cURL session
				$curl = curl_init();

				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $jsonData,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $session",
					"Content-Type: application/json; charset=UTF-8"
					]
				]);
				$jsonResp = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);

				//$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				// Prepare the response
				if ($err) {
					$response = array('estado' => "error", "msg" => $err);
				} else {
					$this->mostrarRespuesta($jsonResp, $httpCode);
				}
           	} 
       	} catch (Exception $e) {
           	$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        }  		
	}

	private function updateDocumentFact(){
		try{
			if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
			$cust0 = $_GET['cust0'];
			$cust1 = $_GET['cust1'];
			$sid = $_GET['sid'];

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "UPDATE RPS.DOCUMENT
										SET CUSTOM0 = '$cust0',
											CUSTOM1 = '$cust1'
										WHERE SID = '$sid' 
										");
			}
			$r = oci_execute($stid);
			if (!$r) {
			
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200);
			}
			
		}catch(Exception $e){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}

		
	}

	private function sendVentaAProxy() {

		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{

				
				$sid =  $_GET['sid'];
				$monto =  floatval($_GET['monto']);
				$cuotas =  intval($_GET['cuotas']);

				$data = array(
					"sid" => $sid,
					"monto" => $monto,
					"cuotas" => $cuotas
				);
				
				$jsonData = json_encode($data);

				$url = "http://localhost:9090/v1/procesos/ventas";

				// Initialize cURL session
				$curl = curl_init();

				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $jsonData,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $session",
					"Content-Type: application/json; charset=UTF-8"
					]
				]);
					
				$jsonResp = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);

				$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				// Prepare the response
				if ($err) {
					$response = array('estado' => "error", "msg" => $err);
				} else {
					$this->mostrarRespuesta($jsonResp, $httpCode);
				}
           	} 
       	} catch (Exception $e) {
           	$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        }  		
	}

	private function sendCancelacionAProxy() {

		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{

				$sid =  $_GET['sid'];
				$ticket = $_GET['ticket'];
				var_dump("sid : ");
				var_dump($sid);
				$data = array(
					"sid" => $sid,
					"ticket" => $ticket,
				);
				
				$jsonData = json_encode($data);

				$url = "http://localhost:9090/v1/procesos/anulaciones";

				// Initialize cURL session
				$curl = curl_init();

				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $jsonData,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $session",
					"Content-Type: application/json; charset=UTF-8"
					]
				]);
					
				$jsonResp = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);

				$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				// Prepare the response
				if ($err) {
					$response = array('estado' => "error", "msg" => $err);
				} else {
					$this->mostrarRespuesta($jsonResp, $httpCode);
				}
           	} 
       	} catch (Exception $e) {
           	$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        }  

	}

	private function sendDevolucionAProxy() {

		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{

				
				$sid =  $_GET['sid'];
				$monto =  $_GET['monto'];
				$ticket =  $_GET['ticket'];

				$data = array(
					"sid" => $sid,
					"ticket" => $ticket,
					"monto" => $monto
				);
				
				$jsonData = json_encode($data);

				$url = "http://localhost:9090/v1/procesos/devoluciones";

				// Initialize cURL session
				$curl = curl_init();

				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $jsonData,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $session",
					"Content-Type: application/json; charset=UTF-8"
					]
				]);
					
				$jsonResp = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);

				$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

				// Prepare the response
				if ($err) {
					$response = array('estado' => "error", "msg" => $err);
				} else {
					$this->mostrarRespuesta($jsonResp, $httpCode);
				}
           	} 
       	} catch (Exception $e) {
           	$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        }    
		
	}
	
	private function sendConsultaAProxy(){
		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
               
                    $referencia = $_GET['referencia'];
					$json = '{
							"referencia": "'.$referencia.'"
						}';


					$url = "http://127.0.0.1:8888/SmartConsulta"; 
					// Initialize cURL session
					$curl = curl_init();

					curl_setopt_array($curl, [
						CURLOPT_URL => $url,
						CURLOPT_RETURNTRANSFER => true,
	
						CURLOPT_CUSTOMREQUEST => "POST",
						CURLOPT_POSTFIELDS => $json,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $session",
						"Content-Type: application/json; charset=UTF-8"
						]
						
						]);

						$response = curl_exec($curl);
						$err = curl_error($curl);

						curl_close($curl);
					if ($err) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
					} else {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 
					}
            }
        } catch (Exception $e) {
            $this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        }  
	}
	
	private function getVersionamientoTienda() {  	
		try {
			//Aqui apunto al servidor de la tienda
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT ID, NOMBRE, VERSION, 
									  TO_DATE(TO_CHAR(FECHA, 'YYYY-MM-DD'), 'YYYY-MM-DD') AS FECHA,
									  ARCHIVO, ACTIVO
									  FROM REPORTUSER.TKPY_TP_CONTROL_VERSIONES
									  WHERE ACTIVO = 'S'");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				return $this->convertirJson($r);
			}
			else
			{
				return ""; 		
			}		
			
			
		} catch (Exception $e) {
			error_log($e->getMessage());
		}			
	}
	
	private function getVersionamientoHQ() {  	
		try {
			//Aqui apunto al servidor de HQ
			$conn = $this->conectarDBOracleCms("10.30.66.10");
			$stid = oci_parse($conn, "SELECT ID, NOMBRE, VERSION, 
									  TO_DATE(TO_CHAR(FECHA, 'YYYY-MM-DD'), 'YYYY-MM-DD') AS FECHA,
									  ARCHIVO, ACTIVO
									  FROM REPORTUSER.TKPY_TP_CONTROL_VERSIONES
									  WHERE ACTIVO = 'S'");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				return $this->convertirJson($r);
			}
			else
			{
				return ""; 		
			}		
			
			
		} catch (Exception $e) {
			error_log($e->getMessage());
		}			
	}

	private function getDescargaArchivo(){
		echo 'Llegamos a la funcion';
		$jsonHQ = $this->getVersionamientoHQ();
		$jsonTienda = $this->getVersionamientoTienda();
		// Ambas funciones devuelven resultados
		if($jsonHQ != "" && $jsonTienda != ""){
			// Convierte los JSON a arrays para poder compararlos
			$arrayHQ = json_decode($jsonHQ, true);
			$arrayTienda = json_decode($jsonTienda, true);
			echo $arrayHQ;
			echo "-------------------------------";
			echo $arrayTienda;
	
			// Compara las versiones
			if($arrayHQ[0]['VERSION'] == /*$arrayTienda[0]['VERSION']*/ '1'){
				echo "Las versiones son iguales.";
			} else {
				echo "Las versiones son diferentes.";
				$filePath = 'http://10.30.66.10/WebClient/Versiones/WebClient.zip';
				$tempFolder = './Temporal/';
				// Comprueba si el archivo existe
				$fileContent = @file_get_contents($filePath);

            	// Verifica si se pudo obtener el contenido del archivo
				if($fileContent === false){
					echo "No se pudo descargar el archivo.";
				} else {
					// Guarda el contenido del archivo en la carpeta temporal
					$saved = file_put_contents($tempFolder."WebClient.zip", $fileContent);
					// Verifica si se pudo guardar el archivo
					if($saved === false){
						echo "No se pudo guardar el archivo en la carpeta temporal.";
					} else {
						echo "El archivo ha sido descargado y guardado en la carpeta temporal.";
						try {
							$this->comprimirOld();
							echo "Se ha respaldado la version actual de la Tienda.";
						} catch (Exception $e) {
							echo 'Error al respaldar la versión actual de la Tienda: ',  $e->getMessage(), "\n";
						}
						try {
							$this->actualizar();
							echo "Se ha actualizado la version actual de la Tienda.";
						} catch (Exception $e) {
							echo 'Error al actualizar la versión actual de la Tienda: ',  $e->getMessage(), "\n";
						}
						try {
							$this->setVersionamientoTienda();
							echo "Se ha actualizado la version actual de la Tienda en la base de Datos.";
						} catch (Exception $e) {
							echo 'Error al actualizar la versión en la base de datos: ',  $e->getMessage(), "\n";
						}
					}
				}
			}
		} else {
			echo "No se pudo obtener la información de una o ambas funciones.";
		}
	}

	private function comprimirOld() {
		$jsonTienda = $this->getVersionamientoTienda();
		if ($jsonTienda != "") {
			$arrayTienda = json_decode($jsonTienda, true);
			$path = $arrayTienda[0]['ARCHIVO'];
			// Quitamos "C:\\" del inicio
			$path = substr($path, 3);
			// Quitamos "\Versiones" del final
			$path = substr($path, 0, -9);
	
			// Establecer la ruta del directorio y el nombre del archivo zip
			$directorio = $path;
			$zipArchivo = dirname($directorio) . DIRECTORY_SEPARATOR . $arrayTienda['NOMBRE'] . $arrayTienda['FECHA'] . '.zip';
	
			// Crear un nuevo objeto ZipArchive
			$zip = new ZipArchive();
			// Abrir el archivo zip
			if ($zip->open($zipArchivo, ZipArchive::CREATE) !== TRUE) {
				exit("No se puede abrir el archivo <$zipArchivo>\n");
			}
	
			// Obtener el contenido del archivo desde la URL
			$fileContents = @file_get_contents($directorio);
			if ($fileContents !== FALSE) {
				// Añadir el contenido al archivo zip
				$zip->addFromString(basename($directorio), $fileContents);
	
				// Cerrar el archivo zip
				$zip->close();
			} else {
				echo "No se pudo abrir la URL <$directorio>\n";
			}
		}
	}
	

	private function actualizar(){
		$jsonTienda = $this->getVersionamientoTienda();
		$arrayTienda = json_decode($jsonTienda, true);
		$path = $arrayTienda[0]['ARCHIVO'];
		// Quitamos "C:\\" del inicio
		$path = substr($path, 3);
		// Quitamos "\Versiones" del final
		$path = substr($path, 0, -19);

		// Establecer la ruta del directorio y el nombre del archivo zip
		$directorio = $path;
		$tempFolder = './Temporal/';
		$zipArchivo = $tempFolder."WebClient.zip";
		//$directorioDestino = DIRECTORY_SEPARATOR.$directorio;
		$directorioDestino = './Temporal/';

		// Crear un nuevo objeto ZipArchive
		$zip = new ZipArchive;
		$res = $zip->open($zipArchivo);
	
		if ($res === TRUE) {
			// Extraer el archivo zip al directorio de destino
			$zip->extractTo($directorioDestino);
			// Cerrar el archivo zip
			$zip->close();
			echo 'El archivo ha sido descomprimido correctamente.';
		} else {
			echo 'No se pudo descomprimir el archivo.';
		}
	}

	private function setVersionamientoTienda() { 

		$jsonTienda = $this->getVersionamientoTienda();
		$arrayTienda = json_decode($jsonTienda, true);

		try {
			// Aquí apunto al servidor de la tienda
			$conn = $this->conectarDBOracle();

			// Aquí puedes obtener los valores que quieres insertar
			$nombre = $arrayTienda[0]['NOMBRE']; // Obtén el nombre
			$version = $arrayTienda[0]['VERSION']+0.1; // Obtén la versión
			$fecha = date('Y-m-d'); // Obtén la fecha
			$archivo = $arrayTienda[0]['ARCHIVO']; // Obtén el archivo
			$activo = $arrayTienda[0]['ACTIVO']; // Obtén el estado activo

			$query = "INSERT INTO REPORTUSER.TKPY_TP_CONTROL_VERSIONES (NOMBRE, VERSION, FECHA, ARCHIVO, ACTIVO) 
					  VALUES (:nombre, :version, TO_DATE(:fecha, 'YYYY-MM-DD'), :archivo, :activo)";
			$stid = oci_parse($conn, $query);

			// Asignar los valores a los parámetros
			oci_bind_by_name($stid, ':nombre', $nombre);
			oci_bind_by_name($stid, ':version', $version);
			oci_bind_by_name($stid, ':fecha', $fecha);
			oci_bind_by_name($stid, ':archivo', $archivo);
			oci_bind_by_name($stid, ':activo', $activo);

			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
			}
		} catch (Exception $e) {
			error_log($e->getMessage());
		}
	}

	private function HuelleroAProxy() {
		try {
			if ($_SERVER['REQUEST_METHOD'] != "GET") {  
				return $this->convertirJson($this->devolverError(1));  
			} else {
				$url = "http://0.0.0.0:8882/GetFingerprint"; 
				// Initialize cURL session
				$curl = curl_init();
	
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "GET",
					CURLOPT_HTTPHEADER => [
						"Auth-Session: $session",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json"
					],
					CURLOPT_PROXY => "10.30.80.165:8882",
					CURLOPT_PROXYTYPE => CURLPROXY_HTTP,
				]);
	
				$response = curl_exec($curl);
				$err = curl_error($curl);
	
				curl_close($curl);
	
				if ($err) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
				} else {
					// Agregar mensaje de conexión exitosa por proxy
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Conexión exitosa por proxy", "response" => $response)), 200); 
				}
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}  		
	}
	
	private function guardarCustom8(){
		try{
			if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
			$refSmart =$_GET['refSmart'];
			$sid = $_GET['sid'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	UPDATE RPS.DOCUMENT
										SET CUSTOM8 = '$refSmart',
											DOC_NO = FISCAL_DOC_NO,
											TRACKING_NO = FISCAL_DOC_NO,
											INVC_POST_DATE = CREATED_DATETIME,
											MODIFIED_DATETIME = CURRENT_TIMESTAMP+ (24/3600) ,
											TENDER_TYPE = 0
										WHERE SID = '$sid' 
										");
			}
			$r = oci_execute($stid);
			if (!$r) {
			
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200);
			}
			
		}catch(Exception $e){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}

		
	}


	private function getActualizaDepositoZout() 
	{  	

		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
			}else{
				if (isset($_REQUEST['json'])) 
				{
					$stringJson =$_REQUEST['json'];
					$json = json_decode($stringJson, true);

					$drawerCloseSid = $json['drawerCloseSid'];
					$depositAmount = $json['depositAmount'];
					
					try {
						
						$query_update = "		UPDATE RPS.ZOUT_CONTROL 
													SET DEPOSIT_AMOUNT = $depositAmount,
													REPORT_XML = UPDATEXML(
													  XMLType(REPORT_XML),
													  '/XZOUT/TENDERSBREAKOUT/CASH/DEPOSIT/text()',
													  $depositAmount
												   ).getClobVal()
													WHERE CLOSE_DRAWER_EVENT_SID = $drawerCloseSid
												";
		
						
						$conn = $this->conectarDBOracle();
						$stid = oci_parse($conn, $query_update);
				
						$r = oci_execute($stid);
						if (!$r) {
							$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
						}else {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200); 
						}
						
		
					} catch (Exception $e) {
							$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
					}

				}else{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				}	
			}

			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}

	private function getLineasVenta(){
		try{
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "select valor from reportuser.tkp_configuracion_prism where activo = 1 and NOMBRE_CONFIGURACION = 'Validar_Nro._de_lineas'");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getDocumentoHQ() {  	
		try {

			$sid = $_GET['sid'];
			//Aqui apunto al servidor de HQ
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT tender_type FROM rps.TENDER WHERE doc_sid = ".$sid."");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}

			// Obtener los resultados
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$conn = $this->conectarDBOracleCms("zlaw1187.samsonite.com");
				$stid = oci_parse($conn, "SELECT tender_type FROM rps.TENDER WHERE doc_sid = ".$sid."");
								
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}

				// Obtener los resultados
				$result =array();        
				while($row =oci_fetch_assoc($stid)) {
					$result[] = $row; 
				}

				if(count($result) > 0){
					$this->mostrarRespuesta($this->convertirJson($result),200);
				}else{
					//
					$resTender = $this->consultarRpro9(
						"SELECT tender_type FROM cms.invc_tender WHERE invc_sid = ".$sid."",
						"SELECT tender_type AS TENDER_TYPE FROM cms.invc_tender WHERE invc_sid = ?",
						array($sid)
					);
					if (!$resTender['ok']) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $resTender['msg'])), 200);
					}

					// Obtener los resultados
					$result = $resTender['rows'];

					if(count($result) > 0){
						$this->mostrarRespuesta($this->convertirJson($result),200);
					}else{
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
					}
				}
			}
				
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}			
	}

	private function getConfiguracion(){
		try {
			//Obtiene configuracion a consultar
			$opc = $_GET['opc'];

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT ACTIVO, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}

	private function getConfiguracionParam($opc){
		try {
			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT ACTIVO, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}
	// Se realiza funcion para buscar IP de RPRO sin retornos de mensajes "mostrarRespuesta"
		private function getConfiguracionParamPRISM($opc){
		try {
			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT ACTIVO, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."' AND ROWNUM <= 1 " );
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				return "";
			}
            $nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
			   return $this->convertirJson($res); 
			}
			else
			{
				return "";		
			}
			
		} catch (Exception $e) {
					return "ERROR ".$e;

		}		
	}

	private function getDatosFinalizacion(){
		try {
			//Obtiene configuracion a consultar

			$conn = $this->conectarDBOracle();

			$opc = $_GET['opc'];
			
			$stid = oci_parse($conn, "
				SELECT 
					(FOLIO_INICIO || '-' || FOLIO_FIN) AS RANGO,
					(SELECT VALOR 
					FROM REPORTUSER.TKP_CONFIGURACION_PRISM 
					WHERE NOMBRE_CONFIGURACION = 'POS_NRO_DIAN_TIENDA') AS COD_DIAN
				FROM REPORTUSER.TKP_CORRELATIVO_DTE
				WHERE TIPO_DOC = '".$opc."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}	
	}

	private function getConfiguracionPromotion($nombre_configuracion){
		try {

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT ACTIVO, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$nombre_configuracion."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				return null;
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}
			      
			return $this->convertirJson($result);
			
		} catch (Exception $e) {
			return null;
		}		
	}

	private function logRecepcion() {
		
		try{
			$condition = $_GET['condicion'];
			$logDirectory = 'C:/Tekappy/LogsRecepciones';
			$message = $_GET['msg'];

			// Verificar si la carpeta principal existe, si no, crearla
			if (!file_exists($logDirectory)) {
				mkdir($logDirectory, 0777, true);
			}
		
			// Establecer las rutas para cada condición
			$logFilePath = '';
		
			if ($condition === 'sin_diferencias') {
				$logFilePath = $logDirectory . '/SinDiferencias';
				if (!file_exists($logFilePath)) {
					mkdir($logFilePath, 0777, true);
				}
				$logFilePath = $logDirectory . '/SinDiferencias/recepciones.log';
				
			} elseif ($condition === 'con_diferencias') {
				// Crear la carpeta si no existe
				$conDiferenciasDir = $logDirectory . '/ConDiferencias';
				if (!file_exists($conDiferenciasDir)) {
					mkdir($conDiferenciasDir, 0777, true);
				}
				
				// Aquí, dependiendo si se muestra el modal o no, se creará una subcarpeta
				$logFilePath = $conDiferenciasDir . '/recepciones.log';
				
				if (strpos($message, 'modal') !== false) {
					// Crear la subcarpeta para Modal si se menciona en el mensaje
					$modalDir = $conDiferenciasDir . '/Modal';
					if (!file_exists($modalDir)) {
						mkdir($modalDir, 0777, true);
					}
					$logFilePath = $modalDir . '/recepciones.log';
				}
			}
			
			// Escribir el mensaje de log
			if ($logFilePath !== '') {
				$logMessage = "[" . date("Y-m-d H:i:s") . "] " . $message . "\n";
				
				// Asegurarse de que el archivo se cree si no existe, y luego se le agregue contenido
				file_put_contents($logFilePath, $logMessage, FILE_APPEND);
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
		
	}


	
/*
	private function getConfiguracionIP($opc){
		try{
			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."'");
			$r = oci_execute($stid);

			// Verificar si la consulta se ejecutó correctamente
        if ($r) {
            // Obtener el resultado
            $row = oci_fetch_assoc($stid);
            
            // Retornar el valor si existe
            if ($row && isset($row['VALOR'])) {
                return $row['VALOR'];
            } else {
                return null;  // Si no se encontró ningún resultado
            }
        } else {
            return null;  // En caso de fallo en la ejecución
        }

		}catch(Exception $e){
			return 0;
		}
	}*/

	private function getChecksHoy(){
		try{
			//Obtiene configuracion a consultar
			$sid = $_GET['sid'];
			$opc = $_GET['opc'];

			$conn = $this->conectarDBOracle();

			$stid = oci_parse($conn, "SELECT CASE WHEN COUNT(*) > 0 THEN 'TRUE' ELSE 'FALSE' END AS RESULTADO FROM RPS.TIME_CLOCK 
			WHERE EMPLOYEE_SID = '".$sid."' AND EVENT_TYPE = ".$opc." AND TRUNC(event_datetime) = TRUNC(SYSDATE)");
			$r = oci_execute($stid);
			$row = oci_fetch_assoc($stid);
			if ($row) {
				$resultadoRep = $row['RESULTADO'];
				$mensajeRep = "";
				if($resultadoRep == 'TRUE'){
					if($opc == 0){
						$mensajeRep = "Usted ya posee un registro para el día de [Entrada]"; 
					}else{
						$mensajeRep = "Usted ya posee un registro para el día de [Salida]"; 
					}

					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $mensajeRep)), 200);
				}else{
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "ok")), 200);
				}
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "no se encontro ningun resultado")), 200);	
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getChecksClock(){
		try {
			//Obtiene configuracion a consultar
			$sid = $_GET['sid'];
			$opc = $_GET['opc'];

			$conn = $this->conectarDBOracle();

			$stid = oci_parse($conn, "SELECT CASE WHEN COUNT(*) > 0 THEN 'TRUE' ELSE 'FALSE' END AS RESULTADO FROM RPS.TIME_CLOCK 
			WHERE EMPLOYEE_SID = '".$sid."' AND EVENT_TYPE = ".$opc." AND TRUNC(event_datetime) = TRUNC(SYSDATE)");
			$r = oci_execute($stid);
			$row = oci_fetch_assoc($stid);
			if ($row) {
				$resultadoRep = $row['RESULTADO'];
				$mensajeRep = "";
				if($resultadoRep == 'TRUE'){
					if($opc == 3){
						$mensajeRep = "Usted ya posee un registro para el día de [Entrada de comida]"; 
					}else{
						$mensajeRep = "Usted ya posee un registro para el día de [Salida de comida]"; 
					}

					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $mensajeRep)), 200);
				}else{
					//consulta si el empleado cuenta con una entrada de jornada
					$stid = oci_parse($conn, "SELECT CASE WHEN EXISTS (SELECT 1 FROM rps.time_clock e WHERE e.event_type = 0 AND e.employee_sid = '".$sid."' AND NOT EXISTS (
						SELECT 1 FROM rps.time_clock s WHERE s.event_type = 1 AND s.employee_sid = e.employee_sid AND s.event_datetime > e.event_datetime)) THEN 'TRUE' ELSE 'FALSE'
						END AS resultado
						FROM dual
					");

					$r = oci_execute($stid);
					$row = oci_fetch_assoc($stid);
					if ($row) {
						$resultado = $row['RESULTADO'];
						//consulta si el empleado cuenta con una salida de colacion
						$stid = oci_parse($conn, "SELECT CASE WHEN EXISTS (SELECT 1 FROM rps.time_clock e WHERE e.event_type = 4 AND e.employee_sid = '".$sid."' AND NOT EXISTS (SELECT 1 FROM rps.time_clock s WHERE s.event_type = 3 AND s.employee_sid = e.employee_sid AND s.event_datetime > e.event_datetime)) THEN 'TRUE' ELSE 'FALSE' END AS resultado FROM dual");
						$r = oci_execute($stid);
						$row = oci_fetch_assoc($stid);

						$resultadoColacion = "";
						if($row){
							$resultadoColacion = $row['RESULTADO'];

							if($resultado == 'TRUE'){
								if($opc == "3" && $resultadoColacion == 'FALSE'){
									$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Ustes no marco su salida a comer, por lo que no se puede registrar el ingreso de comer")), 200);
								}else{
									$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "ok")), 200);
								}
							}else{
								$mensaje = "";
								if($opc == "3"){
									$mensaje = "Usted no marco su entrada de jornada, por lo que no puede marcar su entrada de comida";
								}else{
									$mensaje = "Usted no marco su entrada de jornada, por lo que no puede marcar su salida de comida";
								}

								$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $mensaje)), 200);
							}
						}else{
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "no se encontro ningun resultado para colacion")), 200);
						}
					} else {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "no se encontro ningun resultado")), 200);
					}
				}
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "no se encontro ningun resultado (repetidos)")), 200);
			}

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}

	private function putResponsableCoordenadas() 
	{  	
		if ($_SERVER['REQUEST_METHOD'] != "POST") 
		{  
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
		}else{
			if (isset($_REQUEST['sid']) && isset($_REQUEST['tienda']) && 
				isset($_REQUEST['id_accion']) && isset($_REQUEST['id_usuario']) && 
				isset($_REQUEST['nombre_usuario_tarjeta']) && isset($_REQUEST['coordenadas']) ) 
			{				
				$sid =$_REQUEST['sid'];
				$tienda = $_REQUEST['tienda'];
				$id_accion =$_REQUEST['id_accion'];
				$id_usuario =$_REQUEST['id_usuario'];
				$nombre_usuario_tarjeta =$_REQUEST['nombre_usuario_tarjeta'];
				$coordenadas =$_REQUEST['coordenadas'];

				$formatedResponsableRegistro = $id_accion . ' | ' . $id_usuario . ' | ' . $nombre_usuario_tarjeta . ' | ' . $coordenadas;

				$array_accion_document = ['PAGO', 'PRECIO'];
				$array_accion_voucher = ['ASN'];
				$array_accion_document_nc_no_ref = ['NC'];

				$query = "";
				//QUERY APLICADA PARA ACCIONES CORRESPONDIENTE A: 
				
				//TABLA DOCUMENT
				//PARA NC SIN REF
				if(in_array($id_accion, $array_accion_document_nc_no_ref)){
					$query = " UPDATE RPS.DOCUMENT
								SET HIST_DISC_REASON4 = '$formatedResponsableRegistro'
								WHERE SID = $sid
								AND STORE_NO = '$tienda' 
							";
				}

				//OTROS CASOS
				if(in_array($id_accion, $array_accion_document)){
					$query = " UPDATE RPS.DOCUMENT
								SET HIST_DISC_REASON5 = '$formatedResponsableRegistro'
								WHERE SID = $sid
								AND STORE_NO = '$tienda' 
							";
				}

		        //TABLA VOUCHER
				if(in_array($id_accion, $array_accion_voucher)){
					$query = " UPDATE RPS.VOUCHER
								SET CUST_FLD = '$formatedResponsableRegistro'
								WHERE SID = $sid 
							";
				}


				$conn = $this->conectarDBOracle();
				try {
					$stid = oci_parse($conn, $query);
									
					$r = oci_execute($stid);
					if (!$r) {
						$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
					}
					else
					{
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200); 
					}
					
				} catch (Exception $e) {
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
				}	
							
									
			}else{
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}		
		}		
	} 

	private function getAmbiente(){
		try {
			//Obtiene configuracion a consultar
			$opc = $_GET['opc'];

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array("VALOR" => "PROD")), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}
	
	private function getDocumentItemPorSid(){
		try {
			//Obtiene configuracion a consultar
			$sid = $_GET['sid'];

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT SID, ALU, COMM4_AMT, COMM5_AMT, PRICE, ROW_VERSION, NOTE5 FROM RPS.DOCUMENT_ITEM WHERE SID ='".$sid."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}

	private function getConfiguracionHQ(){
		try {
			//Obtiene configuracion a consultar
			$opc = $_GET['opc'];
			$hostname = $_GET['hostname'];

			$conn = $this->conectarDBOracleCms($hostname);
			
			$stid = oci_parse($conn, "SELECT ACTIVO, VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = '".$opc."'");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}
	
	private function activatePromo(){
		$conn = $this->conectarDBOracle();

		// Aquí puedes obtener los valores que quieres insertar
		$sid = $_GET['sid'];
		$general_pos = $_GET['general_pos'];

		$stid = oci_parse($conn, "UPDATE RPS.PCP_PROMOTION SET GENERAL_ACTIVE = 1 WHERE SID =".$sid."");
		$r = oci_execute($stid);

		
		if ($general_pos == "") {
			$stid = oci_parse($conn, "UPDATE RPS.PCP_PROMOTION SET general_pos = (SELECT MIN(pos) 
  				FROM (
				SELECT LEVEL AS pos
				FROM DUAL
				CONNECT BY LEVEL <= (SELECT MAX(general_pos)+1 FROM rps.PCP_PROMOTION where general_active = 1)
				MINUS
				SELECT general_pos FROM rps.PCP_PROMOTION WHERE general_active = 1
				)WHERE ROWNUM = 1) WHERE SID =".$sid."");
			$r = oci_execute($stid);
		} else {$stid = 
			$stid = oci_parse($conn, "UPDATE RPS.PCP_PROMOTION SET general_pos = ".$general_pos." WHERE SID =".$sid."");
			$r = oci_execute($stid);
		}
		

		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Promoción activada satisfactoriamente")), 200);
		}		
	}

	private function getClerkSid(){
		try{
			$nombre = $_GET['nombre'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "select sid
			from RPS.EMPLOYEE 
			where EMPL_NAME = '".$nombre."'");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getAsnQty(){
		try{
			$store_name = $_GET['store_name'];
			$sid = $_GET['sid'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT isiq.sid, isi.ALU ,isiq.QTY  CANTIDADTIENDA, vi.ORIG_QTY, vi.QTY FROM
				rps.INVN_SBS_ITEM isi
				INNER JOIN rps.INVN_SBS_ITEM_QTY isiq  ON isiq.INVN_SBS_ITEM_SID  = isi.SID
				INNER JOIN rps.STORE s ON s.SID  = isiq.STORE_SID
				INNER JOIN rps.VOU_ITEM vi  ON  vi.ITEM_SID = isi.SID
				INNER JOIN rps.voucher v ON vi.VOU_SID = v.SID 		
				WHERE s.STORE_NAME LIKE '".$store_name."%'
				AND v.SID IN ('".$sid."')");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function deletePrioridad(){
		$conn = $this->conectarDBOracle();

		$sid = $_GET['sid'];

		$stid = oci_parse($conn, "UPDATE RPS.PCP_PROMOTION SET GENERAL_POS = NULL WHERE SID =".$sid."");
		$r = oci_execute($stid);
		
		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Prioridad eliminada")), 200);
		}		
	}

	private function getPrioridad(){
		$conn = $this->conectarDBOracle();

		// Aquí puedes obtener los valores que quieres insertar
		$sid = $_GET['sid'];

		$stid = oci_parse($conn, "SELECT GENERAL_POS, MODIFIED_BY FROM RPS.PCP_PROMOTION WHERE SID =".$sid."");
		$r = oci_execute($stid);

		$row = oci_fetch_assoc($stid);
		if ($row) {
			$this->mostrarRespuesta($this->convertirJson($row),200);
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function postLog() {
		
		try{
			$carpeta = $_GET['carpeta'];
			$message = $_GET['msg'];

			// Verificar si la carpeta principal existe, si no, crearla
			if (!file_exists($carpeta)) {
				mkdir($carpeta, 0777, true);
			}	
		
			// Establecer las rutas para cada condición
			$logFilePath = $carpeta . '/generacionLog.log';

			// Escribir el mensaje de log
			if ($logFilePath !== '') {
				$logMessage = "[" . date("Y-m-d H:i:s") . "] " . $message . "\n";
				
				// Asegurarse de que el archivo se cree si no existe, y luego se le agregue contenido
				file_put_contents($logFilePath, $logMessage, FILE_APPEND);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $logMessage)), 200);
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function guardarArchivoPromo() {
		try {
			if ($_SERVER['REQUEST_METHOD'] == 'POST') {
				$file = $_FILES['file'];
				$sid = $_POST['sid'];
	 
				$baseDir = 'C:\\Tekappy\\promociones\\carga\\' . $sid . '\\';
				if (!is_dir($baseDir)) {
					mkdir($baseDir, 0777, true);
				}
				$targetFile = $baseDir . basename($file['name']);
	 
				// Primero, validar si hay duplicados
				$handle = fopen($file["tmp_name"], "r");
				if ($handle) {
					$skus = [];
					$duplicados = false;
					//$caracteresEspeciales = false;
	 
					while (($line = fgets($handle)) !== false) {
						$line = trim($line); // Eliminar espacios en blanco
	
					// Validar caracteres especiales
					/*
					if (preg_match('/[^a-zA-Z0-9\s]/', $line)) {
						$caracteresEspeciales = true;
						//break; // Salimos si encontramos caracteres especiales
					}	
					*/
					if (in_array($line, $skus)) {
							$duplicados = true;
						  //  break; // Salimos si encontramos un duplicado
					}
						$skus[] = $line; // Agregar SKU al array
					}
					fclose($handle);
					/*
					if ($caracteresEspeciales) {
					   // echo json_encode(["message" => "El archivo contiene valores duplicados."]);
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El archivo contiene caracteres especiales.")), 400);
						return; // Salimos aquí si hay duplicados
					}
				*/
	 
					if ($duplicados) {
					   // echo json_encode(["message" => "El archivo contiene valores duplicados."]);
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El archivo contiene valores duplicados.")), 400);
						return; // Salimos aquí si hay duplicados
					}
				} else {
					//echo json_encode(["message" => "Error abriendo el archivo temporal."]);
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Error abriendo el archivo temporal.")), 400);
					return;
				}
	 
				// Si no hay duplicados, mover el archivo
				if (move_uploaded_file($file["tmp_name"], $targetFile)) {
					//echo json_encode(["message" => "Archivo subido satisfactoriamente."]);
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Archivo subido satisfactoriamente")), 200);
					// Aquí puedes continuar con el procesamiento, como guardar SKUs en la base de datos
				} else {
					http_response_code(500);
					//echo json_encode(["message" => "Error cargando el archivo."]);
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Error cargando el archivo.")), 500);
				}
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function getValidarArchivos(){
		try{
			$conn = $this->conectarDBOracle();

			$promo_sid = $_GET['promo_sid'];

			$stid = oci_parse($conn, "SELECT CAMPO FROM REPORTUSER.TKP_VALIDAR_ARCHIVO_PROMOCION WHERE PROMO_SID=".$promo_sid."");
			$r = oci_execute($stid);

			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function insertFilterPromoPaso(){
		$conn = $this->conectarDBOracle();
		$promo_sid = $_POST['promo_sid'];
		$operator = $_POST['operator'];
		$id = $_POST['id'];
		$field = $_POST['field'];
		$join_operator = $_POST['join_operator'];
		
		//Validamos si existe ALU en promocion
		/*
		$qry_validacion = oci_parse($conn, "select operand from RPS.PCP_VALIDATION_FILTER_ELEMENT where OPERAND = '".$id."' 
		AND RULE_SID = (SELECT sid FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = '".$promo_sid."' ");
		$respuesta_validacion = oci_execute($qry_validacion);
		
		if (count($respuesta_validacion) > 0) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Ya existe alu en promocion")), 200);
            return;			
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "No existe alu en promocion anteriormente")), 200);
		}
		*/
		//fin validacion
		
		$stid = oci_parse($conn, "INSERT INTO REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION (ALU, PROMO_SID, REGLA_VALIDACION_SID, USUARIO, OPERAND, OPERATOR, FIELD, JOIN_OPERATOR)
		 VALUES ('".$id."',".$promo_sid.", 0,(SELECT CREATED_BY FROM RPS.PCP_PROMOTION WHERE SID = ".$promo_sid."), '".$id."', ".$operator.", '".$field."', ".$join_operator.") ");
		$r = oci_execute($stid);

		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro ingresado correctamente")), 200);
		}

	}

	private function insertPromoPaso(){
			$conn = $this->conectarDBOracle();

			// Aquí puedes obtener los valores que quieres insertar
			$lineas = explode("\n", $_POST['ids']);
			$sid = $_POST['sid'];
			$campo = $_POST['campo'];
		

			$field = "";
			$controller_sid = "";
			$operand = "";
			$rule_sid = "";
			$operator = "";
			$join_operator = "";
			

			$stid = oci_parse($conn, "INSERT INTO REPORTUSER.TKP_VALIDAR_ARCHIVO_PROMOCION (PROMO_SID, TIENE_ARCHIVO, CAMPO) 
						VALUES (".$sid.", 1, '".$campo."')");
			$r = oci_execute($stid);


			var_dump("lineas : ".$lineas);
			var_dump("sid: ".$sid);

			$query = "INSERT ALL ";
			$valores = [];
			$placeholders = [];
			
			foreach($lineas as $id){
				$id = trim($id);
				var_dump("id : ". $id);
				$placeholders[] = " INTO REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION (ALU, PROMO_SID, REGLA_VALIDACION_SID, USUARIO, OPERAND, JOIN_OPERATOR) VALUES ('".$id."',".$sid.", 0,(SELECT CREATED_BY FROM RPS.PCP_PROMOTION WHERE SID = ".$sid."), '".$id."', 1) ";
			}
			$query .= implode(" ", $placeholders);
			$query .= " SELECT * FROM dual";
			var_dump($query);
			$stid = oci_parse($conn, $query);
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			} else {
				var_dump("estoy en else");
				$checkFilterQuery = "SELECT FIELD, CONTROLLER_SID, OPERAND, RULE_SID, OPERATOR, JOIN_OPERATOR FROM RPS.PCP_VALIDATION_FILTER_ELEMENT WHERE RULE_SID = (SELECT SID FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = ".$sid.")";
				$stid = oci_parse($conn, $checkFilterQuery);
				$r = oci_execute($stid);
				if($r){
					$results = [];
					while (($row = oci_fetch_assoc($stid)) != false) {
						$results[] = $row;
					}

					if (count($results) > 0) {
						var_dump("UPDATE");
						foreach ($results as $row) {
							$field = $row['FIELD'];
							$controller_sid = $row['CONTROLLER_SID'];
							$operand = $row['OPERAND'];
							$rule_sid = $row['RULE_SID'];
							$operator = $row['OPERATOR'];
							$join_operator = $row['JOIN_OPERATOR'];
						}
						var_dump("Valores : ".$field." ".$controller_sid." ".$operand." ".$rule_sid);

						$stid = oci_parse($conn, "UPDATE REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION SET REGLA_VALIDACION_SID = ".$rule_sid."");
						$r = oci_execute($stid);
						var_dump($r);
						$queryFilterElmnt = "BEGIN RPS.TKPY_INSERT_FILTER_ELEMENT('".$field."',".$controller_sid.",'".$operand."', ".$operator."); END;";
						var_dump($queryFilterElmnt);
						$stid = oci_parse($conn, $queryFilterElmnt);
						$r = oci_execute($stid);
						var_dump($r);
					}
				}
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
			}		
	}
	private function updatePromoPaso(){
		try{
			$conn = $this->conectarDBOracle();
			$promo_sid = $_GET['sid'];

			//Validar si tabla tiene registros
			$stid = oci_parse($conn, "SELECT RULE_SID, FIELD, CONTROLLER_SID, OPERAND, OPERATOR, JOIN_OPERATOR FROM RPS.PCP_VALIDATION_FILTER_ELEMENT WHERE RULE_SID = (SELECT SID FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = ".$promo_sid.")");
			$r = oci_execute($stid);
			if($r){
				$results = [];
				while (($row = oci_fetch_assoc($stid)) != false) {
					$results[] = $row;
				}
				//Obtener los campos necesarios para llamar al procedimiento de almacenado de la tabla de paso
				if (count($results) == 0) {
					var_dump("Promo sin registros");
					$stid = oci_parse($conn, "SELECT SID, CONTROLLER_SID FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = ".$promo_sid."");
					$r = oci_execute($stid);

					if($r){
						$results = [];
						while (($row = oci_fetch_assoc($stid)) != false) {
							$results[] = $row;
						}

						if (count($results) > 0) {
							var_dump("UPDATE");
							foreach ($results as $row) {
								$controller_sid = $row['CONTROLLER_SID'];
								$rule_sid = $row['SID'];
							}

							$stid = oci_parse($conn, "UPDATE REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION SET REGLA_VALIDACION_SID = ".$rule_sid."");
							var_dump($stid);
							$r = oci_execute($stid);

							$queryFilterElmnt = "BEGIN RPS.TKPY_INSERT_FILTER_ELEMENT('alu',".$controller_sid.",'0', 2); END;";
							var_dump($queryFilterElmnt);
							$stid = oci_parse($conn, $queryFilterElmnt);
							$r = oci_execute($stid);
						}
					}
				}else{
					foreach ($results as $row) {
						$rule_sid_updt = $row['RULE_SID'];
						$field_updt = $row['FIELD'];
						$controller_sid_updt = $row['CONTROLLER_SID'];
						$operand_updt = $row['OPERAND'];
						$operator_updt = $row['OPERATOR'];
						$join_operator_updt = $row['JOIN_OPERATOR'];
					}

					$stid = oci_parse($conn, "UPDATE REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION SET REGLA_VALIDACION_SID = ".$rule_sid_updt."");
					var_dump($stid);
					$r = oci_execute($stid);

					$queryFilterElmnt = "BEGIN RPS.TKPY_INSERT_FILTER_ELEMENT('".$field_updt."',".$controller_sid_updt.",'".$operand_updt."', ".$operator_updt."); END;";
					var_dump($queryFilterElmnt);
					$stid = oci_parse($conn, $queryFilterElmnt);
					$r = oci_execute($stid);

				}
			}
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro actualizado correctamente")), 200);
			}

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function insertPromoFilters(){

		$conn = $this->conectarDBOracle();

		$promo_sid = $_GET['sid'];
		//LLamada al procedimiento
		$procedure = 'BEGIN RPS.TKPY_INSERT_PCP_VAL_PRISM('.$promo_sid.'); END;';

		$stmt = oci_parse($conn, $procedure);
		$r = oci_execute($stmt);
		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
		}
	}
	
	private function deletePromo(){
		$conn = $this->conectarDBOracle();

		// Aquí puedes obtener los valores que quieres insertar
		$operand = $_GET['operand'];
		$promo_sid = $_GET['promo_sid'];

		$stid = oci_parse($conn, "DELETE FROM REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION WHERE rownum = 1 and PROMO_SID =".$promo_sid." AND OPERAND ='".$operand."'");
		var_dump("DELETE FROM REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION WHERE rownum = 1 and PROMO_SID =".$promo_sid." AND OPERAND ='".$operand."'");
		$r = oci_execute($stid);
		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error en tabla de paso", "msg" => $e['message'])), 200); 	
		}
		$stid = oci_parse($conn, "DELETE 
			from RPS.PCP_VALIDATION_FILTER_ELEMENT 
			where OPERAND ='".$operand."' and rownum = 1 AND RULE_SID = (SELECT SID FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = ".$promo_sid.")");
		var_dump($stid);
		$r = oci_execute($stid);

		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registros borrados correctamente")), 200);
		}	
	}
	
	private function deletePromos(){
		$conn = $this->conectarDBOracle();

		// Aquí puedes obtener los valores que quieres insertar
		$sid = $_GET['sid'];

		$stid = oci_parse($conn, "DELETE FROM REPORTUSER.TKP_VALIDAR_ARCHIVO_PROMOCION WHERE PROMO_SID =".$sid."");
		$r = oci_execute($stid);

		$stid = oci_parse($conn, "DELETE 
			from RPS.PCP_VALIDATION_FILTER_ELEMENT 
			where RULE_SID = (SELECT SID FROM RPS.PCP_VALIDATION_ITEM_RULE WHERE PROMO_SID = ".$sid.")");
		$r = oci_execute($stid);

		$stid = oci_parse($conn, "DELETE FROM REPORTUSER.TKP_CARGA_PRODUCTO_PROMOCION WHERE PROMO_SID =".$sid."");
		$r = oci_execute($stid);

		if (!$r) {
			$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registros borrados correctamente")), 200);
		}		
	}

	private function updateError(){
		try{
			$errorGuia = $_GET['error_guia'];
			$sid = $_GET['sid'];
			$proceso = $_GET['proceso'];

			$conn = $this->conectarDBOracle();

			if($proceso == 1){
				$stid = oci_parse($conn, " UPDATE RPS.VOUCHER
								SET NOTE = '".$errorGuia."', VOU_CLASS = 2, HELD = 0 WHERE SID = '".$sid."'");
			}else{
				$stid = oci_parse($conn, " UPDATE RPS.VOUCHER
								SET NOTE = '".$errorGuia."' WHERE SID = '".$sid."'");
			}
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getRetenciones(){
		$conn = $this->conectarDBOracle();

		$sid = $_GET['sid'];

		// Aquí puedes obtener los valores que quieres insertar

		$stid = oci_parse($conn, "WITH ConfigValues AS (
				SELECT 
					MAX(CASE WHEN c.NOMBRE_CONFIGURACION = 'PORC_RET_IVA' THEN c.VALOR END) AS IVA,
					MAX(CASE WHEN c.NOMBRE_CONFIGURACION = 'PORC_RET_FUENTE' THEN c.VALOR END) AS FUENTE
				FROM reportuser.tkp_configuracion_prism c
				WHERE c.NOMBRE_CONFIGURACION IN ('PORC_RET_IVA', 'PORC_RET_FUENTE')
			)
			SELECT 
				cv.IVA,
				cv.FUENTE,
				(SELECT s.udf5_string 
				FROM rps.store s 
				WHERE s.sid = ".$sid." 
				FETCH FIRST 1 ROW ONLY) AS ICA
			FROM ConfigValues cv");
		$r = oci_execute($stid);

		if (!oci_execute($stid)) {
			$error = oci_error($stid);
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $error['message'])), 500);
			return;
		}
	
		$row = oci_fetch_assoc($stid);
		if ($row) {
			$this->mostrarRespuesta($this->convertirJson($row), 200);
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Sin resultados")), 200);
		}
	}

	private function updateRebate(){
		$conn = $this->conectarDBOracle();

		$perc = $_GET['perc'];
		$amt = $_GET['amt'];
		$sid = $_GET['sid'];
		// Aquí puedes obtener los valores que quieres insertar

		$stid = oci_parse($conn, "update rps.document set TAX_REBATE_PERC = NVL(TAX_REBATE_PERC, 0) +  ".$perc.", TAX_REBATE_AMT = NVL(TAX_REBATE_AMT, 0) + ".$amt." where sid = ".$sid."");
		//$r = oci_execute($stid);

		if (!oci_execute($stid)) {
			$error = oci_error($stid);
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $error['message'])), 500);
			return;
		}
	
		$row = oci_fetch_assoc($stid);
		if ($row) {
			$this->mostrarRespuesta($this->convertirJson($row), 200);
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Sin resultados")), 200);
		}
	}

	private function getFlagRpro9(){

		$storeno = (int) $_GET['storeno'];
		$folio = (int) $_GET['folio'];
		$fecha = $_GET['fecha'];

		$sqlFlagOracle = "select v.UDF_VALUE FLAG
									from cms.invoice i,cms.store s, cms.INVC_SUPPL invs, cms.UDF_VAL v
									where i.sbs_no = 5
									and i.store_no = ".$storeno."
									and i.fiscal_doc_id = ".$folio."
									and to_char(i.post_date,'yyyy-mm-dd') = '".$fecha."' 
									and S.SBS_NO = i.sbs_no
									and s.store_no = i.store_no 
									and i.INVC_SID = invs.INVC_SID
									and v.UDF_ID = invs.UDF_ID 
									and v.UDF_VAL_ID = invs.UDF_VAL_ID 
									AND v.UDF_VALUE = 'NC Electrónica SR' 
									AND ROWNUM = 1";

		// SQL Server: TOP 1 en vez de ROWNUM; 'Electr_nica' evita problemas de codificacion de la o con tilde
		$sqlFlagSqlServer = "SELECT TOP 1 v.udf_value AS FLAG
									FROM cms.invoice i, cms.store s, cms.invc_suppl invs, cms.udf_val v
									WHERE i.sbs_no = 5
									AND i.store_no = ?
									AND i.fiscal_doc_id = ?
									AND CONVERT(varchar(10), i.post_date, 23) = ?
									AND s.sbs_no = i.sbs_no
									AND s.store_no = i.store_no
									AND i.invc_sid = invs.invc_sid
									AND v.udf_id = invs.udf_id
									AND v.udf_val_id = invs.udf_val_id
									AND v.udf_value LIKE 'NC Electr_nica SR'";

		$resFlag = $this->consultarRpro9($sqlFlagOracle, $sqlFlagSqlServer, array($storeno, $folio, $fecha));
		if (!$resFlag['ok']) {
			exit;
		}

		// Verifica si hay datos
		$rows = [];
		$results = $resFlag['rows'];
		 // Verificar si hay resultados y devolverlos
		if (!empty($results)) {
			$this->mostrarRespuesta($this->convertirJson($results), 200);
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Sin resultados")), 200);
		}
	}

	private function guardarFactMan(){
		try{
			if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
			$valor = $_GET['valor'];
			$sid = $_GET['sid'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	UPDATE RPS.DOCUMENT
										SET CUST_PO_NO = '$valor' WHERE SID = '$sid' ");
			}
			$r = oci_execute($stid);
			if (!$r) {
			
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200);
			}
			
		}catch(Exception $e){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}

		
	}

	private function updateNcFact(){
		try{
			if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
				$cufe_ref = $_GET['cufe_ref'];
				$doc_ref = $_GET['doc_ref'];
				$fecha_ref = $_GET['fecha_ref'];
				$tipo_ref = isset($_GET['tipo_ref']) ? trim($_GET['tipo_ref']) : '';
				$sid = $_GET['sid'];

				$conn = $this->conectarDBOracle();
				if (empty($tipo_ref)) {
					$stid = oci_parse($conn, "UPDATE RPS.DOCUMENT
					SET UDF3_STRING = '$cufe_ref',
						CUSTOM7 = '$fecha_ref',
						REF_ORDER_ORDER_DOC_NO = '$doc_ref'
					WHERE SID = '$sid' 
					");
				}else{
					$stid = oci_parse($conn, "UPDATE RPS.DOCUMENT
					SET UDF3_STRING = '$cufe_ref',
						CUSTOM7 = '$fecha_ref',
						CUSTOM8 = '$tipo_ref',
						REF_ORDER_ORDER_DOC_NO = '$doc_ref'
					WHERE SID = '$sid' 
					");
				}	
				
			}
			$r = oci_execute($stid);
			if (!$r) {
			
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200);
			}
			
		}catch(Exception $e){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}

		
	}

	private function updateFact(){
		try{
			if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{
				$customer_field = $_GET['customer_field'];
				$udf_clob1 = $_GET['udf_clob1'];
				$custom0 = $_GET['custom0'];
				$custom1 = $_GET['custom1'];
				$custom2 = $_GET['custom2'];
				$custom3 = $_GET['custom3'];
				$custom4 = $_GET['custom4'];
				$custom5 = $_GET['custom5'];
				$custom7 = $_GET['custom7'];
				$udf_string2 = $_GET['udf_string2'];
				$fecha_ref = $_GET['fecha_ref'];
				$tracking_no = $_GET['tracking_no'];
				$fiscal_doc_no = $_GET['fiscal_doc_no'];
				$lty_total_redeem_pgm_name = $_GET['lty_total_redeem_pgm_name'];
				$lty_start_balance = $_GET['lty_start_balance'];
				$sid = $_GET['sid'];

				$conn = $this->conectarDBOracle();
				
				$stid = oci_parse($conn, "UPDATE RPS.DOCUMENT
				SET UDF2_STRING = '$udf_string2',
					CUSTOM0 = '$custom0',
					CUSTOM1 = '$custom1',
					CUSTOM2 = '$custom2',
					CUSTOM3 = '$custom3',
					CUSTOM4 = '$custom4',
					CUSTOM5 = '$custom5',
					CUSTOM7 = '$custom7',
					UDF_CLOB = '$udf_clob1',
					CUST_FIELD = '$customer_field',
					CREATED_DATETIME = SYSDATE,
					POST_DATE = SYSDATE,
					COMMENT2 = 'RP',
					TRACKING_NO = '$tracking_no',
					FISCAL_DOC_NO = '$fiscal_doc_no',
					LTY_START_BALANCE = '$lty_start_balance',
					LTY_PGM_NAME = '$lty_total_redeem_pgm_name'
				WHERE SID = '$sid' 
				");
			}
			$r = oci_execute($stid);
			if (!$r) {
			
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Proceso ejecutado exitosamente")), 200);
			}
			
		}catch(Exception $e){
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function updateDocItem() {
		try {
			$sid = $_GET['sid'];
			$note5 = $_GET['note5'];
			$commission4_amount = isset($_GET['commission4_amount']) ? $_GET['commission4_amount'] : null;
			$commission5_amount = isset($_GET['commission5_amount']) ? $_GET['commission5_amount'] : null;
	
			$conn = $this->conectarDBOracle();
			
			$query = "UPDATE rps.DOCUMENT_ITEM SET NOTE5 = '" . $note5 . "'";
			
			if (!is_null($commission4_amount)) {
				$query .= ", COMM4_AMT = '" . $commission4_amount . "'";
			}

			if (!is_null($commission5_amount)) {
				$query .= ", COMM5_AMT = '" . $commission5_amount . "'";
			}

			$query .= " WHERE SID = '" . $sid . "'";

			$stid = oci_parse($conn, $query);
			
			$r = oci_execute($stid);
			
			
			if (!$r) {
				$e = oci_error($stid);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
				return;
			}
			
			if (oci_num_rows($stid) > 0) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Registro actualizado correctamente")), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "No se realizó actualización")), 200);
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e->getMessage())), 200);
		}
	}

	private function getDocumentoRef(){
		try{
			$sid = $_GET['sid'];
			
			$jsonResponse = $this->getConfiguracionParamPRISM("HOSTNAME_HQ");
			$config = json_decode($jsonResponse, true)[0];
			$conn = $this->conectarDBOracleCms($config['VALOR']);

			$stid = oci_parse($conn, "  select CUSTOM0, CUSTOM1, CUSTOM2, CUSTOM3, CUSTOM4, CUSTOM7, TRACKING_NO
			from RPS.DOCUMENT 
			where SID = (select ref_sale_sid from rps.document where sid = ".$sid." )");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "sin campos")), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getDocumentoRefConRef(){
		try{
			$sid = $_GET['sid'];
			
			$jsonResponse = $this->getConfiguracionParamPRISM("HOSTNAME_HQ");
			$config = json_decode($jsonResponse, true)[0];
			$conn = $this->conectarDBOracleCms($config['VALOR']);

			$stid = oci_parse($conn, "  select CUSTOM0, CUSTOM1, CUSTOM2, CUSTOM3, CUSTOM4, CUSTOM7, TRACKING_NO, POS_FLAG1
			from RPS.DOCUMENT 
			where SID =".$sid."");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "sin campos")), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function createTenderRet(){
		try{
			$doc_sid = $_GET["doc_sid"];
			$monto_taken = $_GET["monto_taken"];
			$monto_given = $_GET["monto_given"];
			$monto = $_GET['monto'];
			$creditAuth = $_GET["creditAuth"];
			$authorization_code = $_GET["authorization_code"];
			$tender_type = $_GET["tender_type"];
			$tender_name = $_GET["tender_name"];
			$eftdata14 = $_GET["eftdata14"];
			$card_type_name = $_GET["card_type_name"];
			$username = $_GET["username"];	
			$currency_sid = $_GET["currency_sid"];					

			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "INSERT INTO RPS.TENDER 
			(SID, CREATED_BY, CREATED_DATETIME, CONTROLLER_SID, TENANT_SID, ORIGIN_APPLICATION, ROW_VERSION, DOC_SID, TENDER_TYPE, TENDER_POS, AMOUNT, TAKEN, GIVEN, MATCHED, CURRENCY_SID, TENDER_NAME) 
			SELECT
				rps.getsid() SID,
				'".$username."' CREATED_BY, 
				c.SID CONTROLLER_SID,
				t.SID TENANT_SID,
				'RProPrismWeb',
				1,
				".$doc_sid.", 
				".$tender_type.", 
				5,
				".$monto.",
				".$monto_taken.",
				".$monto_given.",
				1,
				".$currency_sid.",
				'".$tender_name."'
			FROM
				rps.CONTROLLER c
				INNER JOIN rps.TENANT t ON t.CONTROLLER_SID  = c.SID
			 ");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getDescuentoNoFuncCloudPromo() 
	{  	
		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
			}else{
				if (isset($_REQUEST['json'])) 
				{
					$stringJson =$_REQUEST['json'];
					$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/consulta/validez/no-funcionario/PE" ;

					$token = $this->getTokenCupones();
					$tokenJson =json_decode($token, true);
					$access_token = $tokenJson['access_token'];
					$token_type = $tokenJson['token_type'];
					
					$curl = curl_init();

					curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $stringJson,
					CURLOPT_HTTPHEADER => [
					"Authorization: $token_type $access_token",
					"Content-Type: application/json",
					],
					]);

					$response = curl_exec($curl);
					
					$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

					$err = curl_error($curl);
					curl_close($curl);
					
					$msg_data = json_decode($response, true);
					
					//formato para status 400, 401, 500
					$mensaje = $msg_data['mensaje'];
					$detalles = $msg_data['detalles'];
					
					$status_codes_error = [400, 401];
						
									
					if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Timeout'
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
					}elseif ($http_status_code == 0) {    
						$this->getDescuentoFuncCloudPromoReintento($url, $stringJson);
					}
					else{
						if (in_array($http_status_code, $status_codes_error)) {
							$estadoMensaje = array(
								'estado' => 'NOK',
								'mensaje' => $detalles[0]
							);

							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
						} else if ($http_status_code == 202){
				
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
						}else{
							$estadoMensaje = array(
								'estado' => 'NOK',
								'mensaje' => 'Error no controlado. Comuníquese con Soporte.'.$http_status_code
							);
							
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
						}
					}
					
				}else{
					//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
					
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $this->devolverError(2)
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
				}		
			}
		} catch (Exception $e) {
			//$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
			
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'.$http_status_code
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
		}	
	}

	private function getConsumeCloudPromoNoFunc() 
	{  	
		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
			}else{
				if (isset($_REQUEST['json'])) 
				{
					$stringJson =$_REQUEST['json'];
					$url =  $_REQUEST['urlConfigurada'] . "/api/v1/cupones/utilizacion/no-funcionario/PE";

					$token = $this->getTokenCupones();
					$tokenJson =json_decode($token, true);
					$access_token = $tokenJson['access_token'];
					$token_type = $tokenJson['token_type'];
					
					$curl = curl_init();

					curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $stringJson,
					CURLOPT_HTTPHEADER => [
					"Authorization: $token_type $access_token",
					"Content-Type: application/json",
					],
					]);

					$response = curl_exec($curl);
					$http_status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

					$err = curl_error($curl);
					curl_close($curl);
					
					$msg_data = json_decode($response, true);
					$mensaje = $msg_data['mensaje'];
					$detalles = $msg_data['detalles'];
					$status_codes_error = [400, 401, 500];
			
					if ($http_status_code == CURLE_OPERATION_TIMEOUTED) {         
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Timeout'
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 						
					}elseif ($http_status_code == 0) {    
						$this->getConsumeCloudPromoReintento($url, $stringJson);
					}
					else{
					
						if (in_array($http_status_code, $status_codes_error)) {
							$estadoMensaje = array(
								'estado' => 'NOK',
								'mensaje' => $detalles[0]
							);

							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
						} else if ($http_status_code == 202){
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($msg_data))), 200); 
						}else{
							$estadoMensaje = array(
								'estado' => 'NOK',
								'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
							);
							
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
						}
					}
				}else{
					//$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
					
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => $this->devolverError(2)
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200); 
				}		
			}
		} catch (Exception $e) {
			//$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200); 
			
						$estadoMensaje = array(
							'estado' => 'NOK',
							'mensaje' => 'Error no controlado. Comuníquese con Soporte.'
						);
						
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => json_encode($estadoMensaje))), 200);
		}	

		
	} 

	private function updateDocItemNF() {
		try {
			$sid = $_GET['sid'];
			$note6 = $_GET['note6'];
			$note7 = $_GET['note7'];
			$doc_sid = $_GET['doc_sid'];
			$monto_dsco_total = $_GET['monto_dsco_total'];
			$porcentaje_dsco_final = $_GET['porcentaje_dsco_final'];
			$ticket = $_GET['ticket'];
			$due_amt = $_GET['due_amt'];
			$commission2_amount = isset($_GET['commission2_amount']) ? $_GET['commission2_amount'] : null;
			$commission3_amount = isset($_GET['commission3_amount']) ? $_GET['commission3_amount'] : null;
			$price = isset($_GET['price']) ? $_GET['price'] : null;
			$amt_flag = $_GET['amt_flag'];
			$tax_amt = $_GET['tax_amt'];
	
			$conn = $this->conectarDBOracle();
			
			$query = "UPDATE rps.DOCUMENT_ITEM SET NOTE7 = '" . $note7 . "'";
			
			if (!is_null($commission2_amount)) {
				$query .= ", COMM2_AMT = '" . $commission2_amount . "'";
			}

			if (!is_null($commission3_amount)) {
				$query .= ", COMM3_AMT = '" . $commission3_amount . "'";
			}

			$query .= " WHERE SID = '" . $sid . "'";

			$stid = oci_parse($conn, $query);
			
			$r = oci_execute($stid);

			if (!$r) {
				$e = oci_error($stid);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
				return;
			}
			
			$query = "UPDATE rps.DOCUMENT SET  UDF4_FLOAT = " . $monto_dsco_total . " , UDF5_FLOAT = " . $porcentaje_dsco_final . " , NOTES_LOSTDOC = '" . $ticket . "'";
			$query .= " WHERE SID = '" . $doc_sid . "'";

			$stid = oci_parse($conn, $query);
			
			$r = oci_execute($stid);

			
			
			if (!$r) {
				$e = oci_error($stid);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
				return;
			}
			
			if (oci_num_rows($stid) > 0) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Registro actualizado correctamente")), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "No se realizó actualización")), 200);
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e->getMessage())), 200);
		}
	}

	private function getDatosCuponesNoFunc(){
		try{
			$sid = $_GET['sid'];
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "  select SALE_TOTAL_AMT, NOTES_LOSTDOC, UDF4_FLOAT, UDF5_FLOAT FROM RPS.DOCUMENT where SID like '".$sid."'");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function logCupones() {
		
		try{
			$condition = $_GET['condicion'];
			$tipo = $_GET['tipo'];
			$logDirectory = 'C:/Tekappy/LogsCupones';
			$message = $_GET['msg'];

			// Verificar si la carpeta principal existe, si no, crearla
			if (!file_exists($logDirectory)) {
				mkdir($logDirectory, 0777, true);
			}
		
			// Establecer las rutas para cada condición
			$logFilePath = '';
			
			if($tipo === 'funcionario'){
				if ($condition === 'consultas') {
					$logFilePath = $logDirectory . '/CuponesFuncionario/Consultas';
					if (!file_exists($logFilePath)) {
						mkdir($logFilePath, 0777, true);
					}
					$logFilePath = $logDirectory . '/CuponesFuncionario/Consultas/consultas.log';
					
				} elseif ($condition === 'consumos') {
					// Crear la carpeta si no existe
					$conDiferenciasDir = $logDirectory . '/CuponesFuncionario/Consumos';
					if (!file_exists($conDiferenciasDir)) {
						mkdir($conDiferenciasDir, 0777, true);
					}
					
					// Aquí, dependiendo si se muestra el modal o no, se creará una subcarpeta
					$logFilePath = $conDiferenciasDir . '/consumos.log';	
				}
			}else{
				if ($condition === 'consultas') {
					$logFilePath = $logDirectory . '/CuponesNoFuncionario/Consultas';
					if (!file_exists($logFilePath)) {
						mkdir($logFilePath, 0777, true);
					}
					$logFilePath = $logDirectory . '/CuponesNoFuncionario/Consultas/consultas.log';
					
				} elseif ($condition === 'consumos') {
					// Crear la carpeta si no existe
					$conDiferenciasDir = $logDirectory . '/CuponesNoFuncionario/Consumos';
					if (!file_exists($conDiferenciasDir)) {
						mkdir($conDiferenciasDir, 0777, true);
					}
					
					// Aquí, dependiendo si se muestra el modal o no, se creará una subcarpeta
					$logFilePath = $conDiferenciasDir . '/consumos.log';	
				}
			}

			// Escribir el mensaje de log
			if ($logFilePath !== '') {
				$logMessage = "[" . date("Y-m-d H:i:s") . "] " . $message . "\n";
				
				// Asegurarse de que el archivo se cree si no existe, y luego se le agregue contenido
				file_put_contents($logFilePath, $logMessage, FILE_APPEND);
			}

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Log ingresado con exito")), 200);
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
		
	}

	private function logVentas(){
		try{
			$condition = $_GET['condicion'];
			$logDirectory = 'C:/Tekappy/Logs/';
			$message = $_GET['msg'];

			// Verificar si la carpeta principal existe, si no, crearla
			if (!file_exists($logDirectory)) {
				mkdir($logDirectory, 0777, true);
			}
		
			// Establecer las rutas para cada condición
			$logFilePath = '';
		
			if ($condition === 'venta') {
				$logFilePath = $logDirectory . 'Proceso_pago';
				if (!file_exists($logFilePath)) {
					mkdir($logFilePath, 0777, true);
				}
				$logFilePath = $logDirectory . '/Proceso_pago/proceso_pago.log';
				
			} elseif ($condition === 'facturacion') {
				// Crear la carpeta si no existe
				$conDiferenciasDir = $logDirectory . '/Facturacion';
				if (!file_exists($conDiferenciasDir)) {
					mkdir($conDiferenciasDir, 0777, true);
				}
				
				// Aquí, dependiendo si se muestra el modal o no, se creará una subcarpeta
				$logFilePath = $conDiferenciasDir . '/facturacion.log';
				
			}
			
			// Escribir el mensaje de log
			if ($logFilePath !== '') {
				$logMessage = "[" . date("Y-m-d H:i:s") . "] " . $message . "\n";
				
				// Asegurarse de que el archivo se cree si no existe, y luego se le agregue contenido
				file_put_contents($logFilePath, $logMessage, FILE_APPEND);
			}

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Log ingresado con exito")), 200);
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}	
	}

	private function setItemDiscount(){
		try {
			$conn = $this->conectarDBOracle();
			$origin_application =  $_GET["origin_application"];
			$spread = $_GET["spread"];
			$lock_type = $_GET["lock_type"];
			$disc_orig_value = $_GET["disc_orig_value"];
			$prev_price = $_GET["prev_price"];
			$disc_type = $_GET["disc_type"];
			$disc_value = $_GET["disc_value"];
			$disc_reason = $_GET["disc_reason"];
			$disc_source = $_GET["disc_source"];
			$disc_pos = $_GET["disc_pos"];
			$controller_sid = $_GET["controller_sid"];
			$doc_item_sid = $_GET["doc_item_sid"];
			$dsc_promo_name = $_GET["dsc_promo_name"];
			$dsc_promo_group = $_GET["dsc_promo_group"];
			$new_price = $_GET["new_price"];
			$new_disc_perc = $_GET['new_disc_perc'];
			$new_disc_amt = $_GET["new_disc_amt"];

			$stmt = oci_parse($conn, "DELETE FROM RPS.DOCUMENT_ITEM_DISC WHERE DOC_ITEM_SID = :doc_item_sid AND DISC_PROMO_GROUP = :disc_promo_group");
			oci_bind_by_name($stmt, ":doc_item_sid", $doc_item_sid);
			oci_bind_by_name($stmt, ":disc_promo_group", $dsc_promo_group);
			$r = oci_execute($stmt);
			


			$sql = "INSERT INTO RPS.DOCUMENT_ITEM_DISC (
				SID, DISC_ORIG_VALUE, PREV_PRICE, ORIGIN_APPLICATION,
				SPREAD, LOCK_TYPE, DISC_TYPE, DISC_VALUE, DISC_REASON, DISC_SOURCE, DISC_POS, CREATED_BY, CONTROLLER_SID, DOC_ITEM_SID, ROW_VERSION, CREATED_DATETIME, DISC_PROMO_NAME, DISC_PROMO_GROUP, NEW_PRICE, NEW_DISC_PERC, NEW_DISC_AMT 
			  ) VALUES (
				rps.getsid(), :disc_orig_value, :prev_price, :origin_application, :spread, :lock_type,
				:disc_type, :disc_value, :disc_reason, :disc_source, :disc_pos, 'SYSADMIN', :controller_sid, :doc_item_sid, 1, SYSTIMESTAMP, :disc_promo_name, :disc_promo_group, :new_price, :new_disc_perc, :new_disc_amt  
			  )";
			  
			  $stmt = oci_parse($conn, $sql);
			  
			  oci_bind_by_name($stmt, ":disc_orig_value", $disc_orig_value);
			  oci_bind_by_name($stmt, ":prev_price", $prev_price);
			  oci_bind_by_name($stmt, ":origin_application", $origin_application);
			  oci_bind_by_name($stmt, ":spread", $spread);
			  oci_bind_by_name($stmt, ":lock_type", $lock_type);
			  oci_bind_by_name($stmt, ":disc_type", $disc_type);
			  oci_bind_by_name($stmt, ":disc_value", $disc_value);
			  oci_bind_by_name($stmt, ":disc_reason", $disc_reason);
			  oci_bind_by_name($stmt, ":disc_source", $disc_source);
			  oci_bind_by_name($stmt, ":disc_pos", $disc_pos);
			  oci_bind_by_name($stmt, ":controller_sid", $controller_sid);
			  oci_bind_by_name($stmt, ":doc_item_sid", $doc_item_sid);
			  oci_bind_by_name($stmt, ":disc_promo_name", $dsc_promo_name);
			  oci_bind_by_name($stmt, ":disc_promo_group", $dsc_promo_group);
			  oci_bind_by_name($stmt, ":new_disc_perc", $new_disc_perc);
			  oci_bind_by_name($stmt, ":new_price", $new_price);
			  oci_bind_by_name($stmt, ":new_disc_amt", $new_disc_amt);
			  
			$r = oci_execute($stmt);
			
			if (!$r) {
				$e = oci_error($stmt);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function setItemDiscountPrism(){
		try {
			$input = json_decode(file_get_contents("php://input"), true);
			$descuentos = $input['descuentos'];

			$conn = $this->conectarDBOracle();

			foreach ($descuentos as $d) {
				$stmt = oci_parse($conn, "DELETE FROM RPS.DOCUMENT_ITEM_DISC disc
						WHERE EXISTS (
						SELECT 1
						FROM RPS.DOCUMENT_ITEM item
						WHERE item.SID = disc.DOC_ITEM_SID
						AND item.DOC_SID = ".$d['doc_item_sid']."
						)");
				
				$r = oci_execute($stmt);
			
				$sql = "INSERT INTO RPS.DOCUMENT_ITEM_DISC (
					SID, CONTROLLER_SID, CREATED_BY, CREATED_DATETIME,
					DISC_ORIG_VALUE, DISC_POS, DISC_PROMO_GROUP, DISC_PROMO_NAME,
					DISC_REASON, DISC_SOURCE, DISC_TYPE, DISC_VALUE, DOC_ITEM_SID,
					LOCK_TYPE, MODIFIED_BY, MODIFIED_DATETIME, NEW_DISC_AMT, NEW_DISC_PERC,
					NEW_PRICE, NEW_TAX_PERC, ORIGIN_APPLICATION, POST_DATE,
					PREV_PRICE, ROW_VERSION, SPREAD, SPREAD_DOC_DISC_SID, TENANT_SID
				) VALUES (
					rps.getsid(), :controller_sid, :created_by, TO_TIMESTAMP_TZ(:created_datetime, 'YYYY-MM-DD\"T\"HH24:MI:SS.FF3TZH:TZM'),
					:disc_orig_value, :disc_pos, :disc_promo_group, :disc_promo_name,
					:disc_reason, :disc_source, :disc_type, :disc_value, :doc_item_sid,
					:lock_type, :modified_by, 
					CASE WHEN :modified_datetime IS NULL OR :modified_datetime = '' THEN NULL
						ELSE TO_TIMESTAMP_TZ(:modified_datetime, 'YYYY-MM-DD\"T\"HH24:MI:SS.FF3TZH:TZM') END,
					:new_disc_amt, :new_disc_perc,
					:new_price, :new_tax_perc, :origin_application, NULLIF(:post_date, ''),
					:prev_price, :row_version, :spread, NULLIF(:spread_doc_disc_sid, ''), :tenant_sid
				)";

				$stmt = oci_parse($conn, $sql);

				$spread = isset($d['spread']) ? (int)(bool)$d['spread'] : 0;
				// BIND
			
				oci_bind_by_name($stmt, ":controller_sid", $d['controller_sid']);
				oci_bind_by_name($stmt, ":created_by", $d['created_by']);
				oci_bind_by_name($stmt, ":created_datetime", $d['created_datetime']);
				oci_bind_by_name($stmt, ":disc_orig_value", $d['disc_orig_value']);
				oci_bind_by_name($stmt, ":disc_pos", $d['disc_pos']);
				oci_bind_by_name($stmt, ":disc_promo_group", $d['dsc_promo_group']);
				oci_bind_by_name($stmt, ":disc_promo_name", $d['dsc_promo_name']);
				oci_bind_by_name($stmt, ":disc_reason", $d['disc_reason']);
				oci_bind_by_name($stmt, ":disc_source", $d['disc_source']);
				oci_bind_by_name($stmt, ":disc_type", $d['disc_type']);
				oci_bind_by_name($stmt, ":disc_value", $d['disc_value']);
				oci_bind_by_name($stmt, ":doc_item_sid", $d['doc_item_sid']);
				oci_bind_by_name($stmt, ":lock_type", $d['lock_type']);
				oci_bind_by_name($stmt, ":modified_by", $d['modified_by']);
				oci_bind_by_name($stmt, ":modified_datetime", $d['modified_datetime']);
				oci_bind_by_name($stmt, ":new_disc_amt", $d['new_disc_amt']);
				oci_bind_by_name($stmt, ":new_disc_perc", $d['new_disc_perc']);
				oci_bind_by_name($stmt, ":new_price", $d['new_price']);
				oci_bind_by_name($stmt, ":new_tax_perc", $d['new_tax_perc']);
				oci_bind_by_name($stmt, ":origin_application", $d['origin_application']);
				oci_bind_by_name($stmt, ":post_date", $d['post_date']);
				oci_bind_by_name($stmt, ":prev_price", $d['prev_price']);
				oci_bind_by_name($stmt, ":row_version", $d['row_version']);
				oci_bind_by_name($stmt, ":spread", $spread);
				oci_bind_by_name($stmt, ":spread_doc_disc_sid", $d['spread_doc_disc_sid']);
				oci_bind_by_name($stmt, ":tenant_sid", $d['tenant_sid']);

				$r = oci_execute($stmt);
				if (!$r) {
					$e = oci_error($stmt);
					$this->mostrarRespuesta($this->convertirJson([
						'estado' => "error", 
						"msg" => $e['message'],
						"detalle" => $e
					]), 200);
					return;
				}
			}

			$this->mostrarRespuesta($this->convertirJson(['estado' => "ok", "msg" => "Todos los descuentos insertados"]), 200);

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => "error interno"]), 200);
		}
	}

	/* PE: version de Chile (DISC_POS y PREV_PRICE/NEW_DISC_AMT del descuento funcionario; usa disc_promo_group/disc_promo_name) */
	private function setItemDiscountPrismFunc(){
        try {
            $this->escribe_log("InsertarDescuento", "inicio nueva consulta");
 
            $input = json_decode(file_get_contents("php://input"), true);
            $descuentos = $input['descuentos'];
            $sid = $input['sid'];
 
            $this->escribe_log("InsertarDescuento", "input recibido: " . json_encode($input));
 
            $prev_pos = count($descuentos);
            $ultima_pos = count($descuentos) + 1 ;
 
            $this->escribe_log("InsertarDescuento", "cantidad de descuentos a insertar: " . count($descuentos) . " | prev_pos: $prev_pos | ultima_pos: $ultima_pos");
 
            $conn = $this->conectarDBOracle();
            $this->escribe_log("InsertarDescuento", "conexion a Oracle establecida");
 
            $contador = 0;
            foreach ($descuentos as $d) {
 
                $contador++;
                $this->escribe_log("InsertarDescuento", "procesando descuento #$contador: " . json_encode($d));
 
                // Normalizar campos que pueden venir vacíos ('') desde el JSON pero son numéricos/fecha en Oracle
                $post_date = (isset($d['post_date']) && $d['post_date'] !== '') ? $d['post_date'] : null;
                $spread_doc_disc_sid = (isset($d['spread_doc_disc_sid']) && $d['spread_doc_disc_sid'] !== '') ? $d['spread_doc_disc_sid'] : null;
                $modified_datetime = (isset($d['modified_datetime']) && $d['modified_datetime'] !== '') ? $d['modified_datetime'] : null;
 
                $this->escribe_log("InsertarDescuento", "normalizado | post_date: " . var_export($post_date, true) . " | spread_doc_disc_sid: " . var_export($spread_doc_disc_sid, true) . " | modified_datetime: " . var_export($modified_datetime, true));
 
                $sql = "INSERT INTO RPS.DOCUMENT_ITEM_DISC (
                    SID, CONTROLLER_SID, CREATED_BY, CREATED_DATETIME,
                    DISC_ORIG_VALUE, DISC_POS, DISC_PROMO_GROUP, DISC_PROMO_NAME,
                    DISC_REASON, DISC_SOURCE, DISC_TYPE, DISC_VALUE, DOC_ITEM_SID,
                    LOCK_TYPE, MODIFIED_BY, MODIFIED_DATETIME, NEW_DISC_AMT, NEW_DISC_PERC,
                    NEW_PRICE, NEW_TAX_PERC, ORIGIN_APPLICATION, POST_DATE,
                    PREV_PRICE, ROW_VERSION, SPREAD, SPREAD_DOC_DISC_SID, TENANT_SID
                ) VALUES (
                    rps.getsid(), :controller_sid, :created_by, TO_TIMESTAMP_TZ(:created_datetime, 'YYYY-MM-DD\"T\"HH24:MI:SS.FF3TZH:TZM'),
                    :disc_orig_value, :disc_pos, :disc_promo_group, :disc_promo_name,
                    :disc_reason, :disc_source, :disc_type, :disc_value, :doc_item_sid,
                    :lock_type, :modified_by,
                    CASE WHEN :modified_datetime IS NULL THEN NULL
                        ELSE TO_TIMESTAMP_TZ(:modified_datetime, 'YYYY-MM-DD\"T\"HH24:MI:SS.FF3TZH:TZM') END,
                    :new_disc_amt, :new_disc_perc,
                    :new_price, :new_tax_perc, :origin_application, :post_date,
                    :prev_price, :row_version, :spread, :spread_doc_disc_sid, :tenant_sid
                )";
 
                $stmt = oci_parse($conn, $sql);
 
                $spread = isset($d['spread']) ? (int)(bool)$d['spread'] : 0;
                // BIND
 
                oci_bind_by_name($stmt, ":controller_sid", $d['controller_sid']);
                oci_bind_by_name($stmt, ":created_by", $d['created_by']);
                oci_bind_by_name($stmt, ":created_datetime", $d['created_datetime']);
                oci_bind_by_name($stmt, ":disc_orig_value", $d['disc_orig_value']);
                oci_bind_by_name($stmt, ":disc_pos", $d['disc_pos']);
                oci_bind_by_name($stmt, ":disc_promo_group", $d['disc_promo_group']);
                oci_bind_by_name($stmt, ":disc_promo_name", $d['disc_promo_name']);
                oci_bind_by_name($stmt, ":disc_reason", $d['disc_reason']);
                oci_bind_by_name($stmt, ":disc_source", $d['disc_source']);
                oci_bind_by_name($stmt, ":disc_type", $d['disc_type']);
                oci_bind_by_name($stmt, ":disc_value", $d['disc_value']);
                oci_bind_by_name($stmt, ":doc_item_sid", $d['doc_item_sid']);
                oci_bind_by_name($stmt, ":lock_type", $d['lock_type']);
                oci_bind_by_name($stmt, ":modified_by", $d['modified_by']);
                oci_bind_by_name($stmt, ":modified_datetime", $modified_datetime);
                oci_bind_by_name($stmt, ":new_disc_amt", $d['new_disc_amt']);
                oci_bind_by_name($stmt, ":new_disc_perc", $d['new_disc_perc']);
                oci_bind_by_name($stmt, ":new_price", $d['new_price']);
                oci_bind_by_name($stmt, ":new_tax_perc", $d['new_tax_perc']);
                oci_bind_by_name($stmt, ":origin_application", $d['origin_application']);
                oci_bind_by_name($stmt, ":post_date", $post_date);
                oci_bind_by_name($stmt, ":prev_price", $d['prev_price']);
                oci_bind_by_name($stmt, ":row_version", $d['row_version']);
                oci_bind_by_name($stmt, ":spread", $spread);
                oci_bind_by_name($stmt, ":spread_doc_disc_sid", $spread_doc_disc_sid);
                oci_bind_by_name($stmt, ":tenant_sid", $d['tenant_sid']);
 
                $sql_log = strtr($sql, [
                    ":controller_sid"      => "'" . ($d['controller_sid'] ?? '') . "'",
                    ":created_by"           => "'" . ($d['created_by'] ?? '') . "'",
                    ":created_datetime"     => "'" . ($d['created_datetime'] ?? '') . "'",
                    ":disc_orig_value"      => $d['disc_orig_value'] ?? 'NULL',
                    ":disc_pos"             => $d['disc_pos'] ?? 'NULL',
                    ":disc_promo_group"     => "'" . ($d['disc_promo_group'] ?? '') . "'",
                    ":disc_promo_name"      => "'" . ($d['disc_promo_name'] ?? '') . "'",
                    ":disc_reason"          => "'" . ($d['disc_reason'] ?? '') . "'",
                    ":disc_source"          => $d['disc_source'] ?? 'NULL',
                    ":disc_type"            => $d['disc_type'] ?? 'NULL',
                    ":disc_value"           => $d['disc_value'] ?? 'NULL',
                    ":doc_item_sid"         => "'" . ($d['doc_item_sid'] ?? '') . "'",
                    ":lock_type"            => $d['lock_type'] ?? 'NULL',
                    ":modified_by"          => "'" . ($d['modified_by'] ?? '') . "'",
                    ":modified_datetime"    => $modified_datetime === null ? 'NULL' : "'" . $modified_datetime . "'",
                    ":new_disc_amt"         => $d['new_disc_amt'] ?? 'NULL',
                    ":new_disc_perc"        => $d['new_disc_perc'] ?? 'NULL',
                    ":new_price"            => $d['new_price'] ?? 'NULL',
                    ":new_tax_perc"         => $d['new_tax_perc'] ?? 'NULL',
                    ":origin_application"   => "'" . ($d['origin_application'] ?? '') . "'",
                    ":post_date"            => $post_date === null ? 'NULL' : "'" . $post_date . "'",
                    ":prev_price"           => $d['prev_price'] ?? 'NULL',
                    ":row_version"          => $d['row_version'] ?? 'NULL',
                    ":spread"               => $spread,
                    ":spread_doc_disc_sid"  => $spread_doc_disc_sid === null ? 'NULL' : "'" . $spread_doc_disc_sid . "'",
                    ":tenant_sid"           => "'" . ($d['tenant_sid'] ?? '') . "'",
                ]);
 
                $this->escribe_log("InsertarDescuento", "QUERY INSERT #$contador: " . $sql_log);
 
                $this->escribe_log("InsertarDescuento", "ejecutando INSERT para doc_item_sid: " . $d['doc_item_sid']);
 
                $r = oci_execute($stmt);
                if (!$r) {
                    $e = oci_error($stmt);
                    $this->escribe_log("InsertarDescuento", "ERROR en INSERT descuento #$contador: " . json_encode($e));
                    $this->mostrarRespuesta($this->convertirJson([
                        'estado' => "error",
                        "msg" => $e['message'],
                        "detalle" => $e
                    ]), 200);
                    return;
                }
 
                $this->escribe_log("InsertarDescuento", "INSERT descuento #$contador exitoso");
            }
 
            $this->escribe_log("InsertarDescuento", "todos los inserts finalizados, iniciando UPDATE de DISC_POS con ultima_pos=$ultima_pos para sid=$sid");
 
            $sql = "UPDATE RPS.DOCUMENT_ITEM_DISC SET DISC_POS = :ultima_pos  WHERE DISC_REASON = 'DCTOFUNCIONARIO'
                AND DOC_ITEM_SID IN (
                SELECT SID FROM RPS.DOCUMENT_ITEM WHERE DOC_SID = :sid )
                ";
 
            $stmt = oci_parse($conn, $sql);
 
            oci_bind_by_name($stmt, ":ultima_pos", $ultima_pos);
            oci_bind_by_name($stmt, ":sid", $sid);
 
            $r = oci_execute($stmt);
            if (!$r) {
                $e = oci_error($stmt);
                $this->escribe_log("InsertarDescuento", "ERROR en UPDATE DISC_POS: " . json_encode($e));
                $this->mostrarRespuesta($this->convertirJson([
                    'estado' => "error",
                    "msg" => $e['message'],
                    "detalle" => $e
                ]), 200);
                return;
            }
 
            $this->escribe_log("InsertarDescuento", "UPDATE DISC_POS exitoso, iniciando UPDATE de PREV_PRICE / NEW_DISC_AMT");
 
            $sql = "UPDATE RPS.DOCUMENT_ITEM_DISC d
				SET
					d.PREV_PRICE = CASE
						WHEN (
							SELECT d2.NEW_PRICE
							FROM RPS.DOCUMENT_ITEM_DISC d2
							WHERE d2.DOC_ITEM_SID = d.DOC_ITEM_SID
							AND d2.DISC_REASON <> 'DCTOFUNCIONARIO'
							AND d2.DISC_POS = (
								SELECT MAX(d3.DISC_POS)
								FROM RPS.DOCUMENT_ITEM_DISC d3
								WHERE d3.DOC_ITEM_SID = d.DOC_ITEM_SID
									AND d3.DISC_REASON <> 'DCTOFUNCIONARIO'
							)
						) IS NOT NULL
						THEN (
							SELECT d2.NEW_PRICE
							FROM RPS.DOCUMENT_ITEM_DISC d2
							WHERE d2.DOC_ITEM_SID = d.DOC_ITEM_SID
							AND d2.DISC_REASON <> 'DCTOFUNCIONARIO'
							AND d2.DISC_POS = (
								SELECT MAX(d3.DISC_POS)
								FROM RPS.DOCUMENT_ITEM_DISC d3
								WHERE d3.DOC_ITEM_SID = d.DOC_ITEM_SID
									AND d3.DISC_REASON <> 'DCTOFUNCIONARIO'
							)
						)
						ELSE d.PREV_PRICE
					END,

					d.NEW_DISC_AMT = CASE
						WHEN (
							SELECT d2.NEW_PRICE
							FROM RPS.DOCUMENT_ITEM_DISC d2
							WHERE d2.DOC_ITEM_SID = d.DOC_ITEM_SID
							AND d2.DISC_REASON <> 'DCTOFUNCIONARIO'
							AND d2.DISC_POS = (
								SELECT MAX(d3.DISC_POS)
								FROM RPS.DOCUMENT_ITEM_DISC d3
								WHERE d3.DOC_ITEM_SID = d.DOC_ITEM_SID
									AND d3.DISC_REASON <> 'DCTOFUNCIONARIO'
							)
						) IS NOT NULL
						THEN (
							SELECT d2.NEW_PRICE
							FROM RPS.DOCUMENT_ITEM_DISC d2
							WHERE d2.DOC_ITEM_SID = d.DOC_ITEM_SID
							AND d2.DISC_REASON <> 'DCTOFUNCIONARIO'
							AND d2.DISC_POS = (
								SELECT MAX(d3.DISC_POS)
								FROM RPS.DOCUMENT_ITEM_DISC d3
								WHERE d3.DOC_ITEM_SID = d.DOC_ITEM_SID
									AND d3.DISC_REASON <> 'DCTOFUNCIONARIO'
							)
						) - d.NEW_PRICE
						ELSE d.NEW_DISC_AMT
					END

				WHERE d.DISC_REASON = 'DCTOFUNCIONARIO'
				AND d.DOC_ITEM_SID IN (
					SELECT SID
					FROM RPS.DOCUMENT_ITEM
					WHERE DOC_SID = :sid
				)";

            $stmt = oci_parse($conn, $sql);
 
            // PE: se quita el bind de :ultima_pos (no existe en esta query; en Chile genera warning ORA-01036)
            oci_bind_by_name($stmt, ":sid", $sid);
 
            $r = oci_execute($stmt);
            if (!$r) {
                $e = oci_error($stmt);
                $this->escribe_log("InsertarDescuento", "ERROR en UPDATE PREV_PRICE/NEW_DISC_AMT: " . json_encode($e));
                $this->mostrarRespuesta($this->convertirJson([
                    'estado' => "error",
                    "msg" => $e['message'],
                    "detalle" => $e
                ]), 200);
                return;
            }
 
            $this->escribe_log("InsertarDescuento", "UPDATE PREV_PRICE/NEW_DISC_AMT exitoso. Proceso completado correctamente para sid=$sid");
 
            $this->mostrarRespuesta($this->convertirJson(['estado' => "ok", "msg" => "Todos los descuentos insertados"]), 200);
 
        } catch (Exception $e) {
            $this->escribe_log("InsertarDescuento", "EXCEPCION capturada: " . $e->getMessage());
            $this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => "error interno"]), 200);
        }
    }



	private function setTipoConsumoNF(){
		try {
			$conn = $this->conectarDBOracle();
			$tipo =  $_GET["tipo"];
			$sid = $_GET["sid"];
			

			$sql = "UPDATE RPS.DOCUMENT_ITEM_DISC SET TMP_DATA = :tipo WHERE UPPER(DISC_PROMO_GROUP) IN (SELECT tcp.VALOR FROM
				REPORTUSER.TKP_CONFIGURACION_PRISM tcp
				WHERE tcp.NOMBRE_CONFIGURACION ='TIPO_DESC_CNF' AND ACTIVO = 1) 
			 	AND DOC_ITEM_SID IN ( 
				SELECT SID FROM RPS.DOCUMENT_ITEM WHERE DOC_SID = :sid )
				";
			  
			  $stmt = oci_parse($conn, $sql);
			  
			  oci_bind_by_name($stmt, ":tipo", $tipo);
			  oci_bind_by_name($stmt, ":sid", $sid);
			  
			  
			$r = oci_execute($stmt);
			
			if (!$r) {
				$e = oci_error($stmt);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getCuponesNCNF(){
		try {
			$conn = $this->conectarDBOracle();
			$sid = $_GET["sid"];
			$cupon = $_GET["cupon"];
			$alu = $_GET["alu"];

			$sql = "SELECT 
				di.sid AS doc_item_sid,
				di.qty,
			FROM rps.document_item di
			WHERE di.doc_sid = :sid AND di.alu = :alu";
			  
			$stmt = oci_parse($conn, $sql);

			oci_bind_by_name($stmt, ":sid", $sid);
			oci_bind_by_name($stmt, ":alu", $alu);
			  		  
			$r = oci_execute($stmt);
			
			if (!$r) {
				$e = oci_error($stmt);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				return;
			}
	
			// Recorrer los resultados
			$data = array();
			while ($row = oci_fetch_assoc($stmt)) {
				$data[] = $row;
			}
	
			// Devolver datos en formato JSON
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $data)), 200);
		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}


	private function getCuponesVentaNF(){
		try {
			$conn = $this->conectarDBOracle();
			$sid = $_GET["sid"];

			$sql = "SELECT 
					alu,
					CUPON,
					DISC_POS,
					DISC_VALUE,
					PREV_PRICE,
					NEW_PRICE,
					NEW_DISC_PERC,
					vta - dev AS qty_finalizados
				FROM (
					SELECT
						di.alu AS alu,
						did.DISC_PROMO_NAME AS CUPON,
						did.DISC_POS,
						did.DISC_VALUE,
						did.PREV_PRICE,
						did.NEW_PRICE,
						did.NEW_DISC_PERC,		
						CASE
							WHEN did.TMP_DATA = 'VTA' THEN SUM(di.qty)
							ELSE 0
						END AS vta,
						CASE
							WHEN did.TMP_DATA = 'DEV' THEN SUM(di.qty)
							ELSE 0
						END AS dev
					FROM rps.DOCUMENT_ITEM_DISC did
					JOIN rps.DOCUMENT_ITEM di ON did.doc_item_sid = di.sid
					JOIN rps.DOCUMENT d ON di.doc_sid = d.sid
					WHERE UPPER(did.DISC_PROMO_GROUP) IN (SELECT tcp.VALOR FROM
						REPORTUSER.TKP_CONFIGURACION_PRISM tcp
						WHERE tcp.NOMBRE_CONFIGURACION ='TIPO_DESC_CNF' AND ACTIVO = 1)  
					AND d.status = 4
					AND d.sid = :sid
					GROUP BY 
						di.alu,
						did.DISC_PROMO_NAME,
						did.TMP_DATA,
						did.DISC_POS,
						did.DISC_VALUE,
						did.PREV_PRICE,
						did.NEW_PRICE,
						did.NEW_DISC_PERC
				)";
			  
			$stmt = oci_parse($conn, $sql);

			oci_bind_by_name($stmt, ":sid", $sid);
			  		  
			$r = oci_execute($stmt);
			
			if (!$r) {
				$e = oci_error($stmt);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				return;
			}
	
			// Recorrer los resultados
			$data = array();
			while ($row = oci_fetch_assoc($stmt)) {
				$data[] = $row;
			}
	
			// Devolver datos en formato JSON
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $data)), 200);
		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function deleteDescuentoManual(){
		try {

			$conn = $this->conectarDBOracle();
			$doc_sid = $_GET['doc_sid'];

			$stmt = oci_parse($conn, "DELETE FROM RPS.DOCUMENT_ITEM_DISC WHERE DOC_ITEM_SID IN (SELECT SID FROM RPS.DOCUMENT_ITEM WHERE DOC_SID = ".$doc_sid.") AND UPPER(DISC_REASON) = 'PUT_MANUAL_ITEM'");
			$r = oci_execute($stmt);
			
			$this->mostrarRespuesta($this->convertirJson(['estado' => "ok", "msg" => "Todos los descuentos insertados"]), 200);

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => "error interno"]), 200);
		}
	}

	private function getPercepcionCliente(){
		try {
			$conn = $this->conectarDBOracle();
			$sid = $_GET["sid"];

			$sql = "SELECT ALTERNATE_ID1, INFO2 FROM RPS.CUSTOMER WHERE SID = :sid";
			  
			$stmt = oci_parse($conn, $sql);

			oci_bind_by_name($stmt, ":sid", $sid);
			  		  
			$r = oci_execute($stmt);
			
			if (!$r) {
				$e = oci_error($stmt);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				return;
			}
	
			// Recorrer los resultados
			$data = array();
			while ($row = oci_fetch_assoc($stmt)) {
				$data[] = $row;
			}
	
			// Devolver datos en formato JSON
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $data)), 200);
		
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getPercepcionBBDD() {
		try {
			$conn = $this->conectarDBOracle();
			$cuit = $_GET["cuit"];

			$sql = "SELECT 1 FROM REPORTUSER.TKPY_PERCEPCIONES WHERE CUIT = :cuit AND ACTIVO = 'S'";

			$stmt = oci_parse($conn, $sql);
			oci_bind_by_name($stmt, ":cuit", $cuit);
			
			$r = oci_execute($stmt);
			if (!$r) {
				$e = oci_error($stmt);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				return;
			}

			$row = oci_fetch_assoc($stmt);

			$resultado = ($row !== false) ? 'S' : 'N';

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $resultado)), 200);
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}
	
	private function actualizarRemitoReferencia() {
		try {
			$conn = $this->conectarDBOracle();

			$vou_no_ref = $_GET["vou_no_ref"];
			$sid = $_GET["sid"];

			$stid = oci_parse($conn, "UPDATE RPS.voucher SET CUSTOM9 = :vou_no_ref WHERE SID = :sid");
			oci_bind_by_name($stid, ":vou_no_ref", $vou_no_ref);
			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);

			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "validacion correcta")), 200);

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Error interno al validar remito.")), 200);
		}
	}

	private function validarRemitoReferencia() {
		try {
			$conn = $this->conectarDBOracle();

			$vou_no_ref = $_GET["vou_no_ref"];           
			$store_sid = $_GET["store_sid"];  
			$sid = $_GET["sid"];			

			//Primera validacion
			$sql_vou_sid = "SELECT SID FROM RPS.VOUCHER WHERE TRACKING_NO = :vou_no_ref";
			$stmt_vou_sid = oci_parse($conn, $sql_vou_sid);
			oci_bind_by_name($stmt_vou_sid, ":vou_no_ref", $vou_no_ref);
			//oci_bind_by_name($stmt_vou_sid, ":store_sid", $store_sid);
			oci_execute($stmt_vou_sid);

			$row_vou_sid = oci_fetch_assoc($stmt_vou_sid);
			if (!$row_vou_sid) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudo obtener el remito referenciado.")), 200);
				return;
			}

			$vou_sid_ref = $row_vou_sid["SID"];

			// Validación de discrepancias
			$sql_discrepancia = "SELECT QTY, ITEM_NOTE1 FROM RPS.VOU_ITEM WHERE VOU_SID = :vou_sid_ref";
			$stmt_discrepancia = oci_parse($conn, $sql_discrepancia);
			oci_bind_by_name($stmt_discrepancia, ":vou_sid_ref", $vou_sid_ref);
			oci_execute($stmt_discrepancia);
			
			$tiene_discrepancias = false;
			while ($row = oci_fetch_assoc($stmt_discrepancia)) {
				$nota = isset($row["ITEM_NOTE1"]) ? floatval($row["ITEM_NOTE1"]) : null;
				// Si hay alguna discrepancia
				if (!is_null($nota) && $nota != 0) {
					$tiene_discrepancias = true;
					break; // Salimos del bucle
				}
			}
			
			if (!$tiene_discrepancias) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El remito referenciado no tiene discrepancias.")),200	);
				return;
			}

			// Validación si ya se refencio
			$sql_referencia = "SELECT 1 FROM RPS.VOUCHER WHERE CUSTOM9 = :vou_no_ref AND status = 4 ";
			$stmt_referencia = oci_parse($conn, $sql_referencia);
			oci_bind_by_name($stmt_referencia, ":vou_no_ref", $vou_no_ref);
			//oci_bind_by_name($stmt_referencia, ":store_sid", $store_sid);
			oci_execute($stmt_referencia);

			if (oci_fetch_assoc($stmt_referencia)) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El remito referenciado ya fue utilizado anteriormente.")), 200);
				return;
			}
			
			$stid = oci_parse($conn, "UPDATE RPS.voucher SET CUSTOM9 = '".$vou_no_ref."' WHERE SID = ".$sid);
			$r = oci_execute($stid);

			// Si pasa todas las validaciones
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "validacion correcta")), 200);

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Error interno al validar remito.")), 200);
		}
	}

	private function getMontoCodigoNC() {
		try {
			$tracking_no = $_GET["tracking_no"];
			$flag = $_GET["flag"];
			$valor = $_GET["valor"];

			$data = array();

			// PRIMERA CONSULTA: HQ
			$jsonResponse = $this->getConfiguracionParamPRISM("HOSTNAME_HQ");
			$config = json_decode($jsonResponse, true)[0];
			$conn = $this->conectarDBOracleCms($config['VALOR']);

			$sql = "SELECT d.GIVEN_AMT, d.tracking_no
				FROM rps.document d
				WHERE d.tracking_no = :tracking_no
				AND d.status = 4
				AND UPPER(d.POS_FLAG1) = UPPER(:flag)
				AND NOT EXISTS (
					SELECT 1
					FROM rps.tender t
					JOIN rps.tender_credit_card tcc ON t.sid = tcc.tender_sid
					JOIN rps.document d2 ON d2.sid = t.doc_sid
					WHERE (t.tender_name = :valor
					       OR UPPER(tcc.eftdata7) = UPPER(REPLACE(:valor, ' ', '')))   -- TEKAPPY: NC nueva (tender_name 'Nota de Credito', numero en eftdata7)
					AND UPPER(tcc.eftdata6) = UPPER(:flag)
					AND d2.status = 4
				)
				";


			$stmt = oci_parse($conn, $sql);
			oci_bind_by_name($stmt, ":tracking_no", $tracking_no);
			oci_bind_by_name($stmt, ":flag", $flag);
			oci_bind_by_name($stmt, ":valor", $valor);

			if (!oci_execute($stmt)) {
				$e = oci_error($stmt);
				$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => $e['message']]), 200);
				return;
			}

			// Recolectar resultados HQ
			while ($row = oci_fetch_assoc($stmt)) {
				$data[] = $row;
			}

			// Si no hubo datos en HQ, hacer la consulta local
			if (empty($data)) {
				$conn = $this->conectarDBOracle(); 

				$stmt = oci_parse($conn, $sql);
				oci_bind_by_name($stmt, ":tracking_no", $tracking_no);
				oci_bind_by_name($stmt, ":flag", $flag);
				oci_bind_by_name($stmt, ":valor", $valor);

				if (!oci_execute($stmt)) {
					$e = oci_error($stmt);
					$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => $e['message']]), 200);
					return;
				}

				while ($row = oci_fetch_assoc($stmt)) {
					$data[] = $row;
				}
			}

			if (empty($data)) {
				$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => "No se encontró el documento."]), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson(['estado' => "ok", "data" => $data]), 200);
			}

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(['estado' => "error", "msg" => "error interno"]), 200);
		}
	}

	private function getSubRazones(){
		try{
			$nombre = "'".$_GET['nombre']."'";
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "  select NOMBRE_SUB_RAZON
			from REPORTUSER.TKP_SUB_RAZONES 
			where RAZON_DESC like ".$nombre."  AND ACTIVO = 1");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getFolioActualExt() 
	{  	
		try{
			$flag = "'".$_GET['flag']."'";
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "select SERIE, FOLIO_ACTUAL
                           from reportuser.TKP_CORRELATIVO_DTE
                           where TIPO_DOC = " . $flag);
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $response)), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function getUltimoDejarCierre(){
		try {
			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT DRAWER_LEAVE_AMOUNT, force_close, SID, status 
				FROM rps.zout_control 
				WHERE status IN (3, 4) 
				ORDER BY CREATED_DATETIME DESC 
				FETCH FIRST 1 ROWS ONLY");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}


	private function saveCamposDiscrepancia(){
		try {
			$conn = $this->conectarDBOracle();

			$sid_open = $_GET['sid_open'];
			$sid_last = $_GET['sid_last'];

			$query = "INSERT INTO REPORTUSER.TKP_DISCREPANCIA_APERTURA (SID_APERTURA, SID_ULTIMO_CIERRE, FECHA_REGISTRO) 
					VALUES (:sid_open, :sid_last ,CURRENT_TIMESTAMP)";
			$stid = oci_parse($conn, $query);

			// Asignar los valores a los parámetros
			oci_bind_by_name($stid, ':sid_open', $sid_open);
			oci_bind_by_name($stid, ':sid_last', $sid_last);
			
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}

	private function getConfiguracionDatosCD(){
		try {
			

			$conn = $this->conectarDBOracle();
			
			$stid = oci_parse($conn, "SELECT NOMBRE_CONFIGURACION, valor
				FROM reportuser.TKP_CONFIGURACION_PRISM
				WHERE NOMBRE_CONFIGURACION IN ('CD_ZIP', 'CD_CODIGO', 'CD_DIRECCION')
				AND ACTIVO = 1");
			
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
			}
			$result =array();        
			while($row =oci_fetch_assoc($stid)) {
				$result[] = $row; 
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}		
	}

	private function insertAddress(){
		// Conexión a Oracle
		$conn = $this->conectarDBOracle();

		// Leer cuerpo raw
		$cust_sid = $_REQUEST['cust_sid'];
		$controller_sid = $_REQUEST['controller_sid'];
		$address1 = $_REQUEST['address1'];
		$address2 = $_REQUEST['address2'];
		$address3 = $_REQUEST['address3'];
		$address4 = $_REQUEST['address4'];
		
		// Insertar el voucher
		$sql = "
		INSERT INTO rps.CUSTOMER_ADDRESS (
			sid, created_by, created_datetime, controller_sid, origin_application,
			cust_sid, primary_flag, active, address_allow_contact, seq_no, ADDRESS_1, ADDRESS_2, ADDRESS_3, ADDRESS_4
		) VALUES (
			rps.getsid(),
			'SYSADMIN',
			SYSTIMESTAMP,
			".$controller_sid.",
			'RProPrismWeb',
			".$cust_sid.",
			1,
			1,
			0,
			1,
			'".$address1."',
			'".$address2."',
			'".$address3."', 
			'".$address4."'
		)";
		var_dump($sql);
		$stmt = oci_parse($conn, $sql);

		$r = oci_execute($stmt);

		if (!$r) {
			$e = oci_error($stmt);  // Para errores de oci_execute, pase el gestor de sentencia
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
		} else {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "success", "msg" => "Registro insertado correctamente")), 200);
		}

	}

	private function getMontoDeposito(){
		try{
			$sid = $_GET['sid'];
			
			$conn = $conn = $this->conectarDBOracle();

			$stid = oci_parse($conn, "select DEPOSIT_AMOUNT
			from RPS.ZOUT_CONTROL where SID = ".$sid."");
							
			$r = oci_execute($stid);
			
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			}
			else
			{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "sin campos")), 200); 		
			}


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}


	/* ===== Agregado para DescuentoFuncionario (base Chile; compararTotalesDocumento desde MX) ===== */
	private function escribe_log($archivo,$texto){ 
		// PE: misma ruta que Chile (Logs/), pero crea la carpeta y no falla si no puede escribir
		try {
			if (!is_dir("Logs")) { @mkdir("Logs", 0777, true); }
			$ddf = @fopen("Logs/".date("Ymd")."_".$archivo.'.log','a'); 
			if ($ddf !== false) {
				fwrite($ddf,"[".date("r")."] $texto\r\n"); 
				fclose($ddf); 
			}
		} catch (Throwable $t) {}
	}

	private function getEmpleadoEmail(){
		// Portado desde Chile. Cambio: sid como bind variable y respuesta de error sin variables indefinidas.
		try {
			$sid = isset($_GET['sid']) ? trim($_GET['sid']) : '';
			if ($sid === '' || !ctype_digit($sid)) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "sid invalido")), 200);
				return;
			}

			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT email_address FROM rps.customer_email WHERE cust_sid IN 
				(SELECT cust_sid FROM rps.EMPLOYEE WHERE sid = :sid)");
			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
				return;
			}
			$result = array();
			while($row = oci_fetch_assoc($stid)) {
				$result[] = $row;
			}

			if(count($result) > 0){
				$this->mostrarRespuesta($this->convertirJson($result),200);
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Empleado sin correo")), 200);
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
		}
	}

	private function deleteDescuentoCupons() {
		try {
			$conn = $this->conectarDBOracle();

			// Leer datos desde el cuerpo JSON
			$input = json_decode(file_get_contents("php://input"), true);
			$doc_sid =  $_GET['doc_sid'];
			// PE: doc_sid debe ser numerico
			if (!ctype_digit(trim((string)$doc_sid))) {
				throw new Exception("doc_sid inválido");
			}
			$grupos = isset($input["grupos"]) && is_array($input["grupos"]) ? $input["grupos"] : [];

			// Validar doc_sid
			if ($doc_sid <= 0) {
				throw new Exception("doc_sid inválido");
			}

			// Armar lista de grupos
			$grupoStr = "";
			if (!empty($grupos)) {
				$gruposUpper = array_map('strtoupper', $grupos);
				$gruposEscaped = array_map(function($val) {
					return "'" . addslashes($val) . "'";
				}, $gruposUpper);
				$grupoStr = implode(",", $gruposEscaped);
			}

			// Construir la consulta con lógica agrupada correctamente
			$query = "
				DELETE FROM RPS.DOCUMENT_ITEM_DISC 
				WHERE DOC_ITEM_SID IN (
					SELECT SID FROM RPS.DOCUMENT_ITEM WHERE DOC_SID = :doc_sid
				)
				AND (
					UPPER(DISC_REASON) IN ('PUT_MANUAL_ITEM', 'DCTOFUNCIONARIO')
					" . (!empty($grupoStr) ? "OR UPPER(DISC_PROMO_GROUP) IN ($grupoStr)" : "") . "
				)
			";

			$stmt = oci_parse($conn, $query);
			oci_bind_by_name($stmt, ":doc_sid", $doc_sid);

			$r = oci_execute($stmt);

			if (!$r) {
				$e = oci_error($stmt);
				throw new Exception($e["message"]);
			}

			$this->mostrarRespuesta($this->convertirJson([
				'estado' => "ok",
				"msg" => "Descuentos eliminados correctamente"
			]), 200);

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson([
				'estado' => "error",
				"msg" => "Error: " . $e->getMessage()
			]), 500);
		}
	}

	private function deleteDocItemComm() {
		try {
			$sid = $_GET['sid'];
	
			$conn = $this->conectarDBOracle();
			
			$query = "UPDATE rps.DOCUMENT_ITEM SET NOTE5 = NULL";
			
			$query .= ", COMM4_AMT = NULL";
		
			$query .= ", COMM5_AMT = NULL";

			$query .= " WHERE DOC_SID = :sid";

			// PE: sid como bind variable (en Chile se concatena)
			$stid = oci_parse($conn, $query);
			oci_bind_by_name($stid, ":sid", $sid);
			
			$r = oci_execute($stid);
			
			
			if (!$r) {
				$e = oci_error($stid);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200);
				return;
			}
			
			if (oci_num_rows($stid) > 0) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "Registro actualizado correctamente")), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "No se realizó actualización")), 200);
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e->getMessage())), 200);
		}
	}

	private function logDescuentos()
	{
		try {

			$this->escribe_log(
				"DescuentosFinales",
				"inicio nueva consulta"
			);

			// Obtener parámetros del JSON
			$input = json_decode(
				file_get_contents("php://input"),
				true
			);

			$sid = $input['sid'];

			$this->escribe_log(
				"DescuentosFinales",
				"DOC_SID recibido: " . $sid
			);

			// Conexión a Oracle
			$conn = $this->conectarDBOracle();

			// Consulta de descuentos asociados al documento
			$sql = "
				SELECT
					di.doc_sid,
					did.doc_item_sid,
					did.*
				FROM RPS.document_item di
				INNER JOIN RPS.document_item_disc did
					ON did.doc_item_sid = di.sid
				WHERE di.doc_sid = :doc_sid
			";

			$this->escribe_log(
				"DescuentosFinales",
				"SQL: " . $sql
			);

			$stid = oci_parse($conn, $sql);

			oci_bind_by_name(
				$stid,
				":doc_sid",
				$sid
			);

			$r = oci_execute($stid);

			if (!$r) {

				$e = oci_error($stid);

				$this->escribe_log(
					"DescuentosFinales",
					"ERROR SQL: " . $e['message']
				);

				$this->mostrarRespuesta(
					$this->convertirJson(
						array(
							'estado' => "error",
							'msg' => $e['message']
						)
					),
					200
				);

				return;
			}

			// Obtener todos los registros
			$nrows = oci_fetch_all(
				$stid,
				$res,
				null,
				null,
				OCI_FETCHSTATEMENT_BY_ROW
			);

			$this->escribe_log(
				"DescuentosFinales",
				"Cantidad registros encontrados: " . $nrows
			);

			// Imprimir resultado completo en el log
			if ($nrows > 0) {

				$this->escribe_log(
					"DescuentosFinales",
					"Respuesta SELECT: " . print_r($res, true)
				);

				$this->mostrarRespuesta(
					$this->convertirJson($res),
					200
				);

			} else {

				$this->escribe_log(
					"DescuentosFinales",
					"No se encontraron descuentos para DOC_SID: " . $sid
				);

				$this->mostrarRespuesta(
					$this->convertirJson(
						array(
							'estado' => "ok",
							'msg' => "No se encontraron descuentos"
						)
					),
					200
				);
			}

		} catch (Exception $e) {

			$this->escribe_log(
				"DescuentosFinales",
				"EXCEPTION: " . $e->getMessage()
			);

			$this->mostrarRespuesta(
				$this->convertirJson(
					array(
						'estado' => "error",
						'msg' => $e->getMessage()
					)
				),
				200
			);
		}
	}

	private function compararTotalesDocumento() {
		try {
			$conn = $this->conectarDBOracle();
			$doc_sid = $_GET['doc_sid'];

			$query = "
				SELECT 
					d.sid,
					d.transaction_total_amt,
					d.transaction_total_tax_amt,
					d.sale_subtotal,
					NVL(it.total_price, 0) AS total_price,
					NVL(it.total_tax, 0) AS total_tax,
					ROUND(NVL(it.total_price, 0) - d.transaction_total_amt, 2) AS diff_total_amt,
					ROUND(NVL(it.total_tax, 0) - d.transaction_total_tax_amt, 2) AS diff_total_tax_amt
				FROM rps.document d
				LEFT JOIN (
					SELECT 
						doc_sid,
						ROUND(SUM(price), 2) AS total_price,
						ROUND(SUM(tax_amt), 2) AS total_tax
					FROM rps.document_item
					WHERE doc_sid = :doc_sid
					GROUP BY doc_sid
				) it ON it.doc_sid = d.sid
				WHERE d.sid = :doc_sid
			";

			$stmt = oci_parse($conn, $query);
			oci_bind_by_name($stmt, ":doc_sid", $doc_sid);
			oci_execute($stmt);

			$result = oci_fetch_assoc($stmt);

			if ($result) {
				// Evaluar si hay diferencias
				//$hayDiferencias = ($result['DIFF_TOTAL_AMT'] != 0 || $result['DIFF_TOTAL_TAX_AMT'] != 0);
				$hayDiferencias = false;
				// Retornar respuesta con bandera de diferencias
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'ok',
					'diferencias' => $hayDiferencias,
					'datos' => $result
				]), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'No se encontró el documento.'
				]), 404);
			}

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson([
				'estado' => 'error',
				'msg' => 'Error interno'
			]), 500);
		}
	}

}  


$api = new Api();
$api->procesarLLamada();  

?>