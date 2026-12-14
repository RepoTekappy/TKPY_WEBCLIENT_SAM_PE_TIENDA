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

    // IZIPAY - IMPRESION DIRECTA EN LA CAJA WINDOWS (sin servicio HTTP).
    // Nombre exacto instalado para la cuenta que ejecuta PHP.
    // Vacio = impresora predeterminada de esa cuenta de Windows.
    private $_izipayPrinterName = 'EPSON-impresora';
    private $_izipayPaperWidthMm = 80; // Cambiar a 58 para papel de 58 mm.
    private $_izipayLogDir = 'C:/ProgramData/Prism/Izipay/logs';
    private $_izipayTrace = '';
    private $_izipayOperation = '';
    private $_izipayLogFailed = false;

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
	
	private function escribe_log($archivo,$texto){ 
		// Crea Logs/ si no existe y no corta el endpoint si no puede escribir (antes: fwrite(false) -> HTTP 500)
		try {
			if (!is_dir("Logs")) { @mkdir("Logs", 0777, true); }
			$ddf = @fopen("Logs/".date("Ymd")."_".$archivo.'.log','a'); 
			if ($ddf !== false) {
				fwrite($ddf,"[".date("r")."] $texto\r\n"); 
				fclose($ddf); 
			}
		} catch (Throwable $e) {
		}
	}
	
	private function escribe_txt($archivo,$texto){ 
	 $ddf = fopen("C:/Facturas/".date("Ymd")."_".$archivo.'.txt','a'); 
	 fwrite($ddf, "$texto\r\n"); 
	 fclose($ddf); 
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
			array('estado' => "error", "msg" => "El documento no posee items activos")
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
            // Do not expose IZIPAY internal helpers through the legacy dynamic router.
            if (strpos($func, 'izipay') === 0) {
                $this->mostrarRespuesta($this->convertirJson(array('estado'=>'error','msg'=>'Ruta no disponible')), 404);
                return;
            } 
			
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
	
	private function tokenBBDD($ip) 
	{  	
		try {
			/*Token con una vida de 16 horas */
			$conn = $this->conectarDBOracleCms($ip);
			$stid = oci_parse($conn, "	select valor TOKEN
										from REPORTUSER.TKPY_RS_PARAMETROS
										where TIPO = 'TOKEN'
										and ACTIVO = 'S'
										and FECHA >= sysdate - 16/24 
										");
							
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
	
	private function folioBBDD() 
	{  	
		try {

			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select valor FOLIO
										from REPORTUSER.TKPY_RS_PARAMETROS
										where TIPO = 'FOLIO_RS'
										and ACTIVO = 'S' 
										");
							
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
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	INSERT INTO REPORTUSER.TKPY_RS_PARAMETROS
											(TIPO,VALOR,FECHA,ACTIVO)
											VALUES ('FOLIO_RS','0',SYSDATE,'S')
										 ");
		
				$r = oci_execute($stid);
				
				return "0";		
			}
			
		} catch (Exception $e) {
			return "";
		}			
	}
	
	private function obtieneSid() 
	{  	
		try {
			/*Token con una vida de 16 horas */
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select  RPS.GetSid SID
										from DUAL
										");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				return "";	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$obj_json = json_decode($this->convertirJson($res), true);
				$obj_json2 = $obj_json[0];
				$sid = $obj_json2["SID"];
			   return $sid ; 
			}
			else
			{
				return "";		
			}
			
		} catch (Exception $e) {
			return "";
		}			
	} 
	
	private function obtieneDatosBase() 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	SELECT
									  nvl((select valor from reportuser.TKPY_RS_PARAMETROS where tipo = 'USER_DEFAULT' and activo = 'S'),'SYSADMIN') created_by
									  , d.controller_sid controller_sid
									  ,'RSAMSONITE' origin_application
									  ,1 ROW_VERSION
									  ,0 STATUS
									  ,1 USE_VAT
									  ,d.sbs_no SBS_NO
									  ,d.store_no STORE_NO
									  ,d.subsidiary_sid SUBSIDIARY_SID
									  ,d.store_sid STORE_SID
									  ,SYSDATE CREATED_DATETIME
									FROM rps.document d
									WHERE  rownum = 1
									AND D.STORE_NO = nvl((select valor from reportuser.TKPY_RS_PARAMETROS where tipo = 'STORE_DEFAULT' and activo = 'S'),D.STORE_NO)
										");
							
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
	
	private function obtieneRowversion($tabla,$sid) 
	{  	
		try {
			/*Token con una vida de 16 horas */
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select  row_version as ROWVERSION
										from $tabla
										where sid = $sid
										");
							
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				return "";	
			}
			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$obj_json = json_decode($this->convertirJson($res), true);
				$obj_json2 = $obj_json[0];
				$row_version = $obj_json2["ROWVERSION"];
			   return $row_version ; 
			}
			else
			{
				return "";		
			}
			
		} catch (Exception $e) {
			return "";
		}			
	} 
	
	private function obtieneDatosVendedores($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select e.user_name ID_VENDEDOR
										, Upper(e.full_name) NOMBRE 
										from rps.employee e
										where e.active = 1 
										and e.full_name is not null 
										order by e.full_name asc 
										");
							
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
	
	private function obtieneDatosVendedor($user_name) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select e.user_name ID_VENDEDOR
										, Upper(e.full_name) NOMBRE 
										from rps.employee e
										where LOWER(e.user_name) = LOWER('$user_name')
										");
							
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
	
	private function obtieneDatosClientes($filtro) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select c.sid id_cliente,s.sbs_no  id_empresa, info1 rut,c.first_name||' '||c.last_name  nombre, c.email correo
										from rps.customer c,rps.subsidiary s
										where c.active = 1
										and (UPPER(c.last_name) like '%$filtro%'
											or UPPER(c.first_name) like '%$filtro%'
											or UPPER(c.info1) like '%$filtro%'
											or UPPER(c.email) like '%$filtro%'
											)
										and s.sid = c.sbs_sid
										and rownum <= 50

										");
							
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
	
	private function obtieneDatosCliente($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select c.sid sid, cust_id bt_id, c.last_name bt_last_name, c.first_name bt_first_name
										from rps.customer c
										where sid = $sid
										");
							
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
	
	
	private function obtieneDatosCabVentaDTE($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select c.info1 RUT_CLIENTE
											  , TRIM(c.first_name ||' '||c.last_name) NOMBRE_CLIENTE
											  , d.employee1_login_name ID_USUARIO
											  , d.transaction_total_amt MONTO
											  , d.store_no NUMERO_TIENDA
										from rps.document d,rps.customer c
										where d.sid = $sid
										and c.sid(+) = d.bt_cuid
										");
							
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
	
	private function obtieneDatosDetVentaDTE($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select i.alu SKU
											, description1 NOMBRE
											, description1 DESCRIPCION
											, i.qty CANTIDAD
											, i.price PRECIO_UNITARIO
											, i.qty * i.price PRECIO_TOTAL
										from rps.document d, rps.document_item i
										where d.sid = $sid
										and i.doc_sid = d.sid
										order by i.item_pos asc
									  ");
							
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
	
	private function obtieneDatosTiendaDTE($num_tienda) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select s.fiscal_code RUT_EMPRESA
											  ,replace(replace(replace(REPLACE(s.address2,'º',''),'ñ','n'),'Ñ','N'),'''','') DIRECION_DTE
											  ,s.udf2_string  GIRO_DTE
											  ,'2008-03-24'  FECHA_RESOLUCION
											  ,s.udf4_string  RAZON_SOCIAL
											  ,s.udf1_string  COD_SII_SUCURSAL
											  ,replace(replace(replace(REPLACE(s.address5,'º',''),'ñ','n'),'Ñ','N'),'''','') COMUNA
											  ,replace(replace(replace(REPLACE(s.address4,'º',''),'ñ','n'),'Ñ','N'),'''','') ciudad
										from rps.store s
										where s.store_no = $num_tienda
										");
							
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



	private function emitirDTE($tipo_dte,$rut_cliente,$nombre_cliente,$id_usuario, $monto,$json_datos_tienda,$json_productos)
	{	

		if($tipo_dte!="" && $monto !="" && $json_datos_tienda !=""){
			//$urldte = "http://localhost:81/WSFactLocal/DteLocal.asmx?WSDL";
			$urldte = "http://10.30.64.139:81/WSFactLocal/DteLocal.asmx?WSDL";
			$this->escribe_log("CierraVenta", $urldte);
			
			$obj_json = json_decode($json_datos_tienda, true);
			$result	 = $obj_json[0];
				
			$rut_empresa = $result["RUT_EMPRESA"];
			$direcion_dte = $result["DIRECION_DTE"];
			$giro_dte = $result["GIRO_DTE"];
			$fecha_resolucion = $result["FECHA_RESOLUCION"];
			$razon_social = $result["RAZON_SOCIAL"];
			$cod_sii_sucursal = $result["COD_SII_SUCURSAL"];
			$comuna = $result["COMUNA"];
			$ciudad =  $result["CIUDAD"];
			$porc_iva = 19;
			$date = date("d/m/Y"); 
			$boleta = "";
			$mensaje_error  = "";
			$mensaje_boleta = "";
			$detalleProd = "";
			$detalleProdDte = "";
			$emaildte="";
				
			$monto_total = round($monto);
			$cont = 1;

			if($monto > 0){

					$result_json = json_decode($json_productos, true);
					foreach ($result_json as $k => $producto) {

						$sku = $producto["SKU"];
						$nombre = $producto["NOMBRE"];
						$descripcion = $producto["DESCRIPCION"];
						$cantidad = $producto["CANTIDAD"];
						$precio_unitario = $producto["PRECIO_UNITARIO"];
						$precio_total = $producto["PRECIO_TOTAL"];
						
						$detalleProdDte = $detalleProdDte."<Detalle>
										<NroLinDet>$cont</NroLinDet>
										<CdgItem>
											<TpoCodigo>ALU</TpoCodigo>
											<VlrCodigo>$sku</VlrCodigo>
										</CdgItem>
										<NmbItem>$nombre</NmbItem>
										<DscItem>$descripcion</DscItem>
										<QtyItem>$cantidad</QtyItem>
										<UnmdItem>Un.</UnmdItem>
										<PrcItem>$precio_unitario</PrcItem>
										<MontoItem>$precio_total</MontoItem>
									</Detalle>";
									
									$cont = $cont  + 1;
					}
					
					
					if($rut_cliente == ""){
						$rut_cliente = "66666666-6";
						$nombre_cliente = "CLIENTE VENTA RAPIDA";
					}	

					$client = new SoapClient(trim($urldte));
					$resultdte = $client->Solicitar_Folio(array('RutEmpresa' => str_replace("-","",$rut_empresa) ,'TipoDocto' => $tipo_dte));
					$status_dte = $resultdte->Solicitar_FolioResult->Estatus;
					
					if($status_dte  == "0"){
						$boleta = $resultdte->Solicitar_FolioResult->Folio;

						$sysdatetime = date("YmdHis", time());
						$timestamp = date("Y-m-d")."T".date("H:i:s");
						$fecha_emision = date("Y-m-d");
						$rut_receptor = $rut_cliente;
						$nombre_receptor = $nombre_cliente;
						$direcion_receptor = "";
						$comuna_receptor = "";
						$ciudad_receptor = "";
						
						$monto_neto = round($monto_total / (1 + ($porc_iva/100) ));
						$monto_exento = 0;
						$monto_iva = round($monto_total - $monto_neto) ;
						$idcabecera = "R".$rut_empresa."T".$tipo_dte."F".$boleta;
						$vendedor = $id_usuario;
						$direcion_dte = $direcion_dte;// substr($direcion_dte,0,70);
						$giro_dte = $giro_dte; //substr($giro_dte,0,80);	
						$mto_email = "";
						if($emaildte != ""){
							$mto_email = "<Referencia>
											<NroLinRef>2</NroLinRef>
											<CodRef>MTO</CodRef>
											<RazonRef>$emaildte</RazonRef>
											<CodVndor ></CodVndor>
											<CodCaja ></CodCaja>
										</Referencia>";
						}
										
						$plantillaDTEBoleta = "<EnvioBOLETA version=\"1.0\"  xmlns=\"http://www.sii.cl/SiiDte\" xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\" xsi:schemaLocation = \"http://www.sii.cl/SiiDte EnvioBOLETA_v11.xsd\">
												<SetDTE ID = \"ENVBOL-$sysdatetime\">
													<Caratula version = \"1.0\">
														<RutEmisor>$rut_empresa</RutEmisor>
														<RutEnvia>$rut_empresa</RutEnvia>
														<RutReceptor>$rut_receptor</RutReceptor>
														<FchResol>$fecha_resolucion</FchResol>
														<NroResol>1</NroResol>
														<TmstFirmaEnv>$timestamp</TmstFirmaEnv>
														<SubTotDTE>
															<TpoDTE>$tipo_dte</TpoDTE>
															<NroDTE>$boleta</NroDTE>
														</SubTotDTE>
													</Caratula>
													<DTE version = \"1.0\">
														<Documento ID = \"$idcabecera\">
															<Encabezado>
																<IdDoc>
																	<TipoDTE>$tipo_dte</TipoDTE>
																	<Folio>$boleta</Folio>
																	<FchEmis>$fecha_emision</FchEmis>
																	<IndServicio>1</IndServicio>
																	<FchVenc>$fecha_emision</FchVenc>
																</IdDoc>
																<Emisor>
																	<RUTEmisor>$rut_empresa</RUTEmisor>
																	<RznSocEmisor>$razon_social</RznSocEmisor>
																	<GiroEmisor>$giro_dte</GiroEmisor>
																	<CdgSIISucur>$cod_sii_sucursal</CdgSIISucur>
																	<DirOrigen>$direcion_dte</DirOrigen>
																	<CmnaOrigen>$comuna</CmnaOrigen>
																	<CiudadOrigen>$ciudad</CiudadOrigen>
																</Emisor>
																<Receptor>
																	<RUTRecep>$rut_receptor</RUTRecep>
																	<RznSocRecep>$nombre_receptor</RznSocRecep>
																	<DirRecep>$direcion_receptor</DirRecep>
																	<CmnaRecep>$comuna_receptor</CmnaRecep>
																	<CiudadRecep>$ciudad_receptor</CiudadRecep>
																</Receptor>
																<Totales>
																	<MntNeto>$monto_neto</MntNeto>
																	<MntExe>$monto_exento</MntExe>
																	<IVA>$monto_iva</IVA>
																	<MntTotal>$monto_total</MntTotal>
																</Totales>
															</Encabezado>
															$detalleProdDte
															<Referencia>
																<NroLinRef>1</NroLinRef>
																<CodRef>CAJA</CodRef>
																<RazonRef ></RazonRef>
																<CodVndor>$vendedor</CodVndor>
																<CodCaja>RS</CodCaja>
															</Referencia>
															$mto_email
														</Documento>
													</DTE>
												</SetDTE>
											</EnvioBOLETA>";
															
							$plantillaDTEBoleta = str_replace(
										array('ñ', 'Ñ','Á','É','Í','Ó','Ú','á','é','í','ó','ú','&'),
										array('n', 'N','A','E','I','O','U','a','e','i','o','u','Y'),
										$plantillaDTEBoleta
									);					
							
							$this->escribe_log("CierraVenta", $plantillaDTEBoleta);
							
							$soap_data = array('ArchivoTXT' => $plantillaDTEBoleta,'TipoArchivo' => 'XML');	
							$resultdte2 = $client->Carga_TXTBoleta($soap_data);
							$status_dte2 = $resultdte2->Carga_TXTBoletaResult->Estatus;
							
							if($status_dte2  != "0"){
									return "ERROR|No se pudo generar la boleta, por favor contactese con el administrador. Codigo error =".$result2->Carga_TXTBoletaResult->Estatus;	
							}else{
								//$env_xml = base64_encode($plantillaDTEBoleta);
								//$resp_pdf = base64_encode($resultdte2->Carga_TXTBoletaResult->PDF);
								$resp_xml = base64_encode($resultdte2->Carga_TXTBoletaResult->XML);
								return "OK|$boleta|$resp_xml";	
							}		
					}else{
						return "ERROR|No se pudo obtener folio para el DTE, por favor contactese con el administrador";	
					}					
			}else{
				return "ERROR|El monto de la boleta debe ser mayor que 0";	
			}		
		
		}else{
			return "ERROR|No se han ingresado parametros";	
		}//fin el if($tipo_dte!="" && $monto !="")
	}//fin de la funcion
	
	private function enviarVentaRedeban($ip, $sid, $monto, $cuotas) {
		if($ip !="" && $sid !="" && $monto !="" && $cuotas != ""){
				$url = 'http://'.$ip.':9090/v1/procesos/ventas';
				$this->escribe_log("enviarVentaRedeban", $url);

				// Hacer la solicitud al endpoint
				$token = $this->obtenerToken($ip); 

				$data = array(
					"sid" => $sid,
					"monto" => floatval($monto),
					"cuotas" => intval($cuotas)
				);
				
				$jsonData = json_encode($data);


				// Initialize cURL session
				$curl = curl_init();
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $jsonData,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $token",
					"Content-Type: application/json; charset=UTF-8"
					]
				]);
					
				$response = curl_exec($curl);
				$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
				$err = curl_error($curl);
				curl_close($curl);

				// Prepare the response
				if ($err) {
					return "ERROR|No se pudo conectar con el servidor. Código HTTP: $http_code";
				} else {
					return "OK|$response";
				}
			}else{
				return "ERROR|No se han ingresado parametros";	
			}
	}//fin de la funcion

	private function emitirDTERedeban($ip, $sid, $proceso)
	{	

		if($ip !="" && $sid !="" && $proceso !=""){
			$url = 'http://'.$ip.':9090/v1/procesos/facturacion';
			$this->escribe_log("emitirDTERedeban", $url);

			// Hacer la solicitud al endpoint
			$token = $this->obtenerToken($ip); 

			$data = array(
				"proceso" => $proceso,
				"sid" => $sid
			);
			
			$jsonData = json_encode($data);

			$curl = curl_init();
			curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $jsonData,
				CURLOPT_HTTPHEADER => [
					"Auth-Session: $token",
					"Content-Type: application/json; charset=UTF-8"
				],
			]);

			$response = curl_exec($curl);
			$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
			$err = curl_error($curl);
			curl_close($curl);
			
			// Validar la respuesta del servidor
			if($err){
				return "ERROR|No se pudo conectar con el servidor. Código HTTP: $http_code";
			}else{
				$response_data = json_decode($response, true);

				if ($response_data["estado"] !== "ERROR") {
					$folio = $response_data["datos_proceso"]["fiscal_document_number"];
					$consecutivo_documento = $response_data["datos_proceso"]["consecutivo_documento"];
					$fecha_respuesta = $response_data["datos_proceso"]["fecha_respuesta"];

					// Log exitoso
					$this->escribe_log("CierraVenta", "Boleta generada: $folio | $consecutivo_documento | $fecha_respuesta");

					//$resp = base64_encode($response);
					return "OK|$folio|$response";
				} else {
					$mensaje_error = $response_data["pos_mensaje"];
					return "ERROR|$mensaje_error";
				}		
			} 	
		}else{
			return "ERROR|No se han ingresado parametros";	
		}
	}//fin de la funcion
	
	private function obtieneTED($xml_b64) 
	{  	
		try {

			$xml = base64_decode($xml_b64);
			$pos_ini = strpos($xml, "<TED version=\"1.0\">");
			$pos_fin = strpos($xml, "</TED>");
			$ted = substr($xml,$pos_ini, $pos_fin - $pos_ini);
			
			return str_replace("<TED version=\"1.0\">","<TED>",$ted."</TED>");
		} catch (Exception $e) {
			return "";
		}			
	} 
	
	/*METODOS PARA INTEGRACION CON RSAMSONITE*/
	private function obtenerFolioBBDD() 
	{  	
		$json_folio = $this->folioBBDD();
		if($json_folio == "0"){
				return "1";
		}else{
			$obj_json = json_decode($json_folio, true);
			$obj_json2 = $obj_json[0];
			$folio = $obj_json2["FOLIO"];
			$folio = $folio + 1;
			return $folio;
		}
	}
	
	/*METODOS PARA INTEGRACION CON RSAMSONITE*/
	private function obtenerToken($ip) 
	{  	
		try {	
			$json_token = $this->tokenBBDD($ip);
			if($json_token == "" || ($json_token && json_decode($json_token, true)[0]["TOKEN"] == null)){
				$conn = $this->conectarDBOracleCms($ip);
				$stid = oci_parse($conn, "	DELETE FROM REPORTUSER.TKPY_RS_PARAMETROS
											where TIPO = 'TOKEN'
										 ");
		
				$r = oci_execute($stid);
				
			
				$url = 'http://'.$ip.'/v1/rest/auth';
				$curl = curl_init();
				
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
				
				$pos = strpos($header, "Auth-Nonce:");
				$AuthNonce = trim(str_replace("Auth-Nonce:","",substr($header, $pos,22)));

				$AuthNonceNumerico = intval($AuthNonce,10);
				$AuthNonceResponse =(intval($AuthNonceNumerico/13,10)%99999)*17;

				curl_close($curl);
				


				$url = 'http://'.$ip.'/v1/rest/auth?usr='.$this->getVar("{wTB2j-D7KtU0VS6FurM7Cxrb4gZiuLGXCYzTak50evGo_oHcTsAxmQ_9mwZ9}").'&pwd='.$this->getVar("{lNN3hbmCyalIflpdcfvLQqXQ_AR-PEPw_jYrt4_St6G7vIbJEsYsilDvkVchxO-KVeWS}");
				$curl = curl_init();
				
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true,
					CURLOPT_HTTPHEADER => [
						"Auth-Nonce: $AuthNonce",
						"Auth-Nonce-Response: $AuthNonceResponse",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
				
				$pos = strpos($header, "Auth-Session:");
				$AuthSession = trim(str_replace("Auth-Session:","",substr($header, $pos,47)));
				curl_close($curl);				

				$conn = $this->conectarDBOracleCms($ip);
				$stid = oci_parse($conn, "	INSERT INTO REPORTUSER.TKPY_RS_PARAMETROS
											(TIPO,VALOR,FECHA,ACTIVO)
											VALUES ('TOKEN','$AuthSession',SYSDATE,'S')
										 ");
		
				$r = oci_execute($stid);
				
				$url = 'http://'.$ip.'/v1/rest/sit?ws=webclient';
				$curl = curl_init();
				
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true,
					CURLOPT_HTTPHEADER => [
						"Auth-Session: $AuthSession",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
								
				curl_close($curl);				

				
				
				return $AuthSession;
			}else{
				$obj_json = json_decode($json_token, true);
				$obj_json2 = $obj_json[0];
				$token = $obj_json2["TOKEN"];
				return $token;
			}	
		} catch (Exception $e) {
				
		}				
	}
	
	
	private function obtenerTokenLogin($ip,$user,$password) 
	{  	
		try {	

				$url = 'http://'.$ip.'/v1/rest/auth';
				$curl = curl_init();
				
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
				
				$pos = strpos($header, "Auth-Nonce:");
				$AuthNonce = trim(str_replace("Auth-Nonce:","",substr($header, $pos,22)));

				$AuthNonceNumerico = intval($AuthNonce,10);
				$AuthNonceResponse =(intval($AuthNonceNumerico/13,10)%99999)*17;

				curl_close($curl);
				


				$url = 'http://'.$ip.'/v1/rest/auth?usr='.$user.'&pwd='.$password;
				$curl = curl_init();
				
				
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true,
					CURLOPT_HTTPHEADER => [
						"Auth-Nonce: $AuthNonce",
						"Auth-Nonce-Response: $AuthNonceResponse",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
				
				
				$pos = strpos($header, "Auth-Session:");
				$AuthSession = trim(str_replace("Auth-Session:","",substr($header, $pos,47)));
				curl_close($curl);				
				
				$url = 'http://'.$ip.'/v1/rest/sit?ws=webclient';
				$curl = curl_init();
								
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_HEADER => true,
					CURLOPT_HTTPHEADER => [
						"Auth-Session: $AuthSession",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				$header_size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
				$header = substr($response, 0, $header_size);
								
				curl_close($curl);				
				
				return $AuthSession;
		} catch (Exception $e) {
				
		}				
	}
	
	private function getDatosLogin($usuario) 
	{  	

		try {

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select e.FULL_NAME NOMBRE,
											  '' APELLIDO,
											  '' CARGO,
											  e.sid||'-'||store_no CODIGO_EXTERNO,
											  '' EMAIL,
											  'Samsonite CO' EMPRESA,
											  '' FOTO,
											  '' ID_EMPRESA_GRUPO_USUARIO,
											  e.sid ID_USUARIO,
											  'CO' PAIS,
											  S.ADDRESS4 ST_CIUDAD,
											  S.SID ST_CODIGO_EXTERNO,
											  S.ADDRESS2 || S.ADDRESS3 ST_DIRECCION,
											  S.SID ST_ID_TIENDA,
											  '' ST_IMAGEN,
											  S.STORE_CODE ST_NEMOTECNICO,
											  S.STORE_NAME ST_NOMBRE,
											  (SELECT VALOR FROM  REPORTUSER.tkpy_rs_parametros rs2 WHERE rs2.tipo = 'COD_SMART')  ST_PLATAFORMA_PAGO_MED_PAGOS ,
											  '8039a43d91b9c5382240749908b0167a8b9366e5' ST_PLATAFORMA_PAGO_PASS ,
											  '5dfd63bb-ddf6-4b6b-bfd1-8b0a6fd8a499' ST_PLATAFORMA_PAGO_URL,
											  'SAMSONITE' ST_PLATAFORMA_PAGO_USER,
											  '' POLITICA_CAMBIO,
											  '' TICKET_CAMBIO,
											  '' URL_SERVICIO
										from rps.employee e,rps.store s, REPORTUSER.tkpy_rs_parametros rs
										where UPPER(USER_NAME) = UPPER('$usuario')
										and rs.tipo = 'STORE_DEFAULT'
										and s.store_no = rs.valor
										and s.sbs_sid = (select sid from rps.subsidiary where sbs_no = 2)
										and rownum = 1
											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$recalcular = "N";
					/*foreach ($res as $col) {
						$precio = intval($col["PRECIO_FINAL_EXTENDIDO_CON_IMP"]);
						$resto = $precio % 10;
						if($resto > 0 ){
							$precio_redondeado = $precio - $resto ;
							if($this->redondeaPrecio($sid,$col["TOKEN"],$ip,$col["ROW_VERSION"],$precio_redondeado) == "OK"){
								$recalcular = "S";
							}			
						}	
					}
					*/

					if($recalcular == "N"){
						return $this->convertirJson($res);
					}else{
						return $this->getVentaDetalle($sid,$ip);
					}		
				}
				else
				{
					return "[]";		
				}		

		} catch (Exception $e) {
			return "[]";
		}				
	}
	
	private function getPing() 
	{  	
		try {
			$this->mostrarRespuesta($this->convertirJson(array('status' => "ok", "msg" => "Ping Realizdo con exito")), 200);
		} catch (Exception $e) {
				
		}				
	}
	
	private function getVentasproceso() 
	{  	

		try {

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select d.sid id_venta
											,Trim(NVL(c.first_name,'Cliente Venta Rapida')||' '||NVL(c.last_name,''))  nombre_cliente
											,d.bt_email correo
											,to_char(d.created_datetime,'dd-mm-yyyy HH24:mi') fecha
											,1 id_tipo_venta
											,null es_reserva
											,decode(d.status,0,1,2,1,3,1,4,2,d.status) id_estado_venta
											,c.info1 rut
											,Trim(NVL(c.first_name,'Cliente Venta Rapida')||' '||NVL(c.last_name,'')) nombre
											,c.sid id_cliente
											,d.employee1_sid id_vendedor
											,d.employee1_full_name  nombre_vendedor
											,d.eft_invc_no id_pago
											from rps.document d, RPS.customer c,rps.employee e
											where d.status <> 4
											and d.origin_application = 'RSAMSONITE'
											and c.sid(+) = d.bt_id
											and e.sid(+) = d.employee1_sid
											and rownum <= 50
											order by d.created_datetime desc
											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$this->mostrarRespuesta(strtolower($this->convertirJson($res)), 200); 
				}
				else
				{
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(6)), 200); 		
				}		

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getVenta($sid,$ip) 
	{  	

		try {

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select d.sid id_venta
											,d.store_sid id_tienda 
											,c.sid id_cliente
											,Trim(NVL(c.first_name,'Cliente Venta Rapida')||' '||NVL(c.last_name,''))  nombre_cliente
											,decode(d.status,0,1,2,1,3,1,4,2,d.status) id_estado_venta
											,d.transaction_total_amt monto
											,null trx_codigo_externo
											,null trx_codigo_autorizacion
											,null trx_num_operacion
											,d.tender_name trx_medio_pago
											,null trx_num_cuotas
											,null trx_estado
											,null id_tipo_dte
											,d.tracking_no num_folio_dte
											,d.bt_email email_envio
											,null fecha_pago
											,null unidades
											,3348 id_terminal
											,null id_venta_externo
											,null fecha_integracion
											,1 id_tipo_venta
											,null es_reserva
											,c.info1 rut
											,Trim(NVL(c.first_name,'Cliente Venta Rapida')||' '||NVL(c.last_name,''))  nombre
											,d.bt_email correo
											,d.eft_invc_no id_pago
											,d.employee1_sid id_vendedor
											,d.employee1_full_name  nombre_vendedor
											,'#ITEMS#' items
											from rps.document d, RPS.customer c,rps.employee e
											where d.sid = $sid
											and d.origin_application = 'RSAMSONITE'
											and c.sid(+) = d.bt_id
											and e.sid(+) = d.employee1_sid
											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$json_cabecera = $this->convertirJson($res);
					$json_items = $this->getVentaDetalle($sid,$ip); 
					$json_cabecera_final = str_replace("#ITEMS#",$json_items,$json_cabecera);
					
					return $json_cabecera_final;
				}
				else
				{
					return "[]";		
				}		

		} catch (Exception $e) {
			return "[]";
		}				
	}
	
	private function getVentaDetalle($sid,$ip) 
	{  	

		try {

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select di.sid token
											,di.sid id_empresa_producto
											,di.alu sku
											,di.scan_upc ean
											,di.description1 descripcion_corta 
											,di.description1 descripcion_larga
											,null id_empresa_categoria
											,null talla
											,null color
											,null temporada
											,Round(price - tax_amt,2) precio_sin_impuesto
											,Round(price * di.qty,2) precio_con_impuesto
											,Round(disc_amt,2) descuento
											,di.qty cantidad
											,Round(orig_price - orig_tax_amt,2) precio_final_unitario_sin_imp
											,Round((orig_price - orig_tax_amt)*qty,2) precio_final_extendido_sin_imp
											,Round((price-tax_amt)/qty,2) precio_final_unitario_con_imp
											,Round(price,2) precio_final_extendido_con_imp
											,null lote
											,null serie
											,'S' activo
											,null codigo_externo_prod
											,row_version row_version
											from rps.document_item di
											where di.doc_sid = $sid

											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					$recalcular = "N";
					/*foreach ($res as $col) {
						$precio = intval($col["PRECIO_FINAL_EXTENDIDO_CON_IMP"]);
						$resto = $precio % 10;
						if($resto > 0 ){
							$precio_redondeado = $precio - $resto ;
							if($this->redondeaPrecio($sid,$col["TOKEN"],$ip,$col["ROW_VERSION"],$precio_redondeado) == "OK"){
								$recalcular = "S";
							}			
						}	
					}
					*/

					if($recalcular == "N"){
						return $this->convertirJson($res);
					}else{
						return $this->getVentaDetalle($sid,$ip);
					}		
				}
				else
				{
					return "[]";		
				}		

		} catch (Exception $e) {
			return "[]";
		}				
	}
	
	private function existeProducto($sku,$sid) 
	{  	

			
		try {

				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select i.sid invn_sbs_item_sid 
												   ,d.store_sid fulfill_store_sid
												   ,d.sbs_no fulfill_store_sbs_no
												  ,d.store_no fulfill_store_no
											from rps.invn_sbs_item i,RPS.invn_sbs_item_qty q, rps.document d
											where d.sid = $sid
											and (UPPER(i.alu) = UPPER('$sku') or to_char(i.upc) = '$sku' or to_char(i.upc) = LTRIM('$sku', '0') )
											and q.invn_sbs_item_sid(+) = i.sid
											and (q.qty > 0 or i.non_inventory = 1)
											and q.store_sid(+) = d.store_sid
										 ");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					
					return $this->convertirJson($res);
				}
				else
				{
					return "N";		
				}		

		} catch (Exception $e) {
			return "N";
		}				
	}
	
	private function getLogin() 
	{  	
		try {
			$ip =$_REQUEST['ip'];
			$user =$_REQUEST['user'];
			$pass =$_REQUEST['pass'];
			$token = $this->obtenerTokenLogin($ip,$user,$pass); 
			
			if(strpos($token,"Unauthorized") !== false){				
				$this->mostrarRespuesta($this->convertirJson(array('status' => "error", "error" => "Usuario o passwoord incorrectos")), 200); 
			}else{
				$token = $this->obtenerToken($ip); 
				$datos = $this->getDatosLogin($user) ;
				$obj_json = json_decode($datos, true);
				$obj_json2 = $obj_json[0];
				
				$nombre = $obj_json2["NOMBRE"];
				$apellido = $obj_json2["APELLIDO"];
				$cargo = $obj_json2["CARGO"];
				$codigo_externo = $obj_json2["CODIGO_EXTERNO"];
				$email = $obj_json2["EMAIL"];
				$empresa = $obj_json2["EMPRESA"];
				$foto = $obj_json2["FOTO"];
				$id_empresa_grupo_usuario = $obj_json2["ID_EMPRESA_GRUPO_USUARIO"];
				$id_usuario = $obj_json2["ID_USUARIO"];
				$pais = $obj_json2["PAIS"];
				$st_ciudad = $obj_json2["ST_CIUDAD"];
				$st_codigo_externo = $obj_json2["ST_CODIGO_EXTERNO"];
				$st_direccion = $obj_json2["ST_DIRECCION"];
				$st_id_tienda = $obj_json2["ST_ID_TIENDA"];
				$st_imagen = $obj_json2["ST_IMAGEN"];
				$st_nemotecnico = $obj_json2["ST_NEMOTECNICO"];
				$st_nombre = $obj_json2["ST_NOMBRE"];
				$plataforma_pago_med_pagos = $obj_json2["PLATAFORMA_PAGO_MED_PAGOS"];
				$plataforma_pago_pass = $obj_json2["PLATAFORMA_PAGO_PASS"];
				$plataforma_pago_url = $obj_json2["PLATAFORMA_PAGO_URL"];
				$plataforma_pago_user = $obj_json2["PLATAFORMA_PAGO_USER"];
				$politica_cambio = $obj_json2["POLITICA_CAMBIO"];
				$ticket_cambio = $obj_json2["TICKET_CAMBIO"];
				$url_servicio = $obj_json2["URL_SERVICIO"];

				
				$usuario = [
							[
								"id_usuario" => "$id_usuario",
								"codigo_externo" => "$codigo_externo",
								"nombre" => "$nombre",
								"apellido" => "$apellido",
								"email" => null,
								"foto" => null,
								"cargo" => null,
								"id_empresa_grupo_usuario" => null,
								"empresa" => "$empresa",
								"pais" => "$pais",
								"tiendas" => [
									[
										"id_tienda" => "$st_id_tienda",
										"codigo_externo" => "$st_codigo_externo",
										"nemotecnico" => "$st_nemotecnico",
										"nombre" => "$st_nombre",
										"imagen" => null,
										"direccion" => "$st_direccion",
										"ciudad" => "$st_ciudad",
										"politica_cambio" => "",
										"ticket_cambio" => "",
										"url_servicio" => null,
										"plataforma_pago_url" => "$plataforma_pago_url",
										"plataforma_pago_user" => "$plataforma_pago_user",
										"plataforma_pago_pass" => "$plataforma_pago_pass",
										"plataforma_pago_med_pagos" => "$plataforma_pago_med_pagos"
									]
								],
								"permisos" => [
									["modulo" => "reserva"],
									["modulo" => "inventario_offline"],
									["modulo" => "recepcion_offline"],
									["modulo" => "transferencia"],
									["modulo" => "devolucion"],
									["modulo" => "vendedor"],
									["modulo" => "crear_cliente"]
								],
								"tipos_venta" => [
									["id_tipo_venta" => 1, "nombre" => "Venta Rapida"],
									["id_tipo_venta" => 2, "nombre" => "Venta con despacho a domicilio"],
									["id_tipo_venta" => 3, "nombre" => "Reserva venta"]
								]
							]
						];
				
				$this->mostrarRespuesta($this->convertirJson(array('status' => "ok", "error" => "", "token" => "NOAPLICA", "usuario"=> $usuario )), 200); 
			}		
		} catch (Exception $e) {
				
		}				
	}
	
	
	private function getCrearVenta() 
	{  	

		try {
			$this->escribe_log("CrearVenta", "************** getCrearVenta  ****************" );

			$ip =$_REQUEST['ip'];
			$this->escribe_log("CrearVenta", $ip);

			$token = $this->obtenerToken($ip); 
			$this->escribe_log("CrearVenta", $token);

			$sid = $this->obtieneSid(); 
			$this->escribe_log("CrearVenta", $sid );

			$json_base = $this->obtieneDatosBase(); 
			
			$this->escribe_log("CrearVenta", $json_base );

			$obj_json = json_decode($json_base, true);
			$obj_json2 = $obj_json[0];

			
			$created_by = $obj_json2["CREATED_BY"];
			$origin_application = $obj_json2["ORIGIN_APPLICATION"];
			$sbs_no = $obj_json2["SBS_NO"];
			$store_no = $obj_json2["STORE_NO"];
			$subsidiary_sid = $obj_json2["SUBSIDIARY_SID"];
			$store_sid = $obj_json2["STORE_SID"];

			$mensaje = '[{"sid": "'.$sid.'",
						"created_by": "'.$created_by.'",
						"origin_application": "'.$origin_application.'",
						"subsidiary_uid":"'.$subsidiary_sid.'",
						"store_uid":"'.$store_sid.'",
						"original_store_uid":"'.$store_sid.'",
						"pos_flag1": "03 Boleta Venta E.",
						"comment2": "RSAMSONITE"
						}]';
			
			
			$url = 'http://'.$ip.'/v1/rest/document';
		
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
			"Auth-Session: $token",
			"Content-Type: application/json; charset=UTF-8",
			"Accept: application/json,version=2"
			],
			]);

			$response = curl_exec($curl);
			$err = curl_error($curl);
			
			$this->escribe_log("CrearVenta", $response );

			curl_close($curl);
			
			
			/*Actualizar datos de vendedor*/
			$json_base = $this->obtieneDatosVendedor($created_by); 
			$obj_json = json_decode($json_base, true);
			$obj_json2 = $obj_json[0];
			$user_name = $obj_json2["ID_VENDEDOR"];
			$full_name = $obj_json2["NOMBRE"];
			
			$query_update = "	update RPS.document T
										set (employee1_login_name, employee1_full_name,cashier_login_name,cashier_full_name) 
										= (select e.user_name, Upper(e.full_name),e.user_name, Upper(e.full_name)
											from rps.employee e
											where LOWER(e.user_name) = LOWER('$created_by'))
										where T.SID = $sid
									";

			$this->escribe_log("CrearVenta", $query_update );
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, $query_update);
	
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}else {
				$json_base = $this->getVenta($sid,$ip); 
				$json_base = strtolower($json_base);
				$json_base = str_replace('"[]"','[]',$json_base);
				$json_base = str_replace('"[','[',$json_base);
				$json_base = strtolower(str_replace(']"',']',$json_base));
				$this->escribe_log("CrearVenta", $json_base );
				

				if ($err) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
				} else {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json_base)), 200); 
				}
			}

			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getBorrarVenta() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			
			$conn = $this->conectarDBOracle($ip);
			$stid = oci_parse($conn, "	DELETE FROM RPS.DOCUMENT
										where SID = $sid 
									 ");
	
			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" =>"Registro Eliminado" )), 200); 
			}	
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getJsonVenta() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			
			$json_base = $this->getVenta($sid,$ip); 
			$json_base = str_replace('"[]"','[]',$json_base);
			$json_base = str_replace('"[','[',$json_base);
			$json_base = strtolower(str_replace(']"',']',$json_base));

			if ($err) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json_base)), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getVendedores() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			
			$json_base = $this->obtieneDatosVendedores($sid,$ip); 

			if ($err) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $json_base)), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getClientes() 
	{  	

		try {
			$filtro =$_REQUEST['filtro'];
			$ip =$_REQUEST['ip'];
			
			$json_base = $this->obtieneDatosClientes(strtoupper($filtro),$ip); 

			if ($err) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
			} else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "data" => $json_base)), 200); 
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getActualizaVendedor() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			$vendedor =$_REQUEST['vendedor'];
			
			try {
				$json_base = $this->obtieneDatosVendedor($vendedor); 
				$obj_json = json_decode($json_base, true);
				$obj_json2 = $obj_json[0];
				$user_name = $obj_json2["ID_VENDEDOR"];
				$full_name = $obj_json2["NOMBRE"];
				
				$query_update = "	update RPS.document T
											set (employee1_login_name, employee1_full_name,cashier_login_name,cashier_full_name) 
											= (select e.user_name, Upper(e.full_name),e.user_name, Upper(e.full_name)
												from rps.employee e
												where LOWER(e.user_name) = LOWER('$vendedor'))
											where T.SID = $sid
										";

				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, $query_update);
		
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}else {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'vendedor'=>"$full_name",  "msg" => "Proceso ejecutado exitosamente")), 200); 
				}
				

			} catch (Exception $e) {
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getActualizaClienteVenta() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			$cliente =$_REQUEST['cliente'];
			
			try {
				$json_base = $this->obtieneDatosCliente($cliente); 
				$obj_json = json_decode($json_base, true);
				$obj_json2 = $obj_json[0];
				$user_name = $obj_json2["ID_VENDEDOR"];
				$full_name = $obj_json2["NOMBRE"];
				
				$query_update = "	update RPS.document T
											set (bt_cuid, bt_id,bt_last_name,bt_first_name) 
											= (select c.sid sid, cust_id bt_id, c.last_name bt_last_name, c.first_name bt_first_name
												from rps.customer c
												where sid = '$cliente')
											where T.SID = $sid
										";

				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, $query_update);
		
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
				}else {
					$json_base = $this->getVenta($sid,$ip); 
					$json_base = str_replace('"[]"','[]',$json_base);
					$json_base = str_replace('"[','[',$json_base);
					$json_base = strtolower(str_replace(']"',']',$json_base));
					

					if ($err) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
					} else {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json_base)), 200); 
					}
				}
				

			} catch (Exception $e) {
					$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			}
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function redondeaPrecio($sid,$item,$ip,$rownumber,$precio) 
	{  	

		try {
				$token = $this->obtenerToken($ip); 

				$mensaje = '[{"manual_disc_value": '.$precio.', "manual_disc_type": 0}]';

				$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/item/'.$item.'?filter=row_version,eq,'.$rownumber;
				
				$curl = curl_init();

				curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "PUT",
				CURLOPT_POSTFIELDS => $mensaje,
				CURLOPT_HTTPHEADER => [
				"Auth-Session: $token",
				"Content-Type: application/json; charset=UTF-8",
				"Accept: application/json,version=2"
				],
				]);

				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);
				var_dump($url);
				var_dump($mensaje);
				var_dump($response);
				if ($err) {
					return "$err";					
				} else {
					return "OK";
				}

		} catch (Exception $e) {
			return "$e";	
		}				
	}
	
	private function getAddProducto() 
	{  	

		try {
			$sid =$_REQUEST['sid'];
			$sku =$_REQUEST['sku'];
			$ip =$_REQUEST['ip'];
			
			$this->escribe_log("BuscaProducto",$sid);
			$this->escribe_log("BuscaProducto",$sku);
			$this->escribe_log("BuscaProducto",$ip);
			
			$existe_producto = $this->existeProducto($sku,$sid); 

			if ($existe_producto == "N") {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No existe el producto o no tiene stock")), 200); 
			} else {
				$token = $this->obtenerToken($ip); 
				
				$obj_json = json_decode($existe_producto, true);
				$obj_json2 = $obj_json[0];

												  
				$invn_sbs_item_sid = $obj_json2["INVN_SBS_ITEM_SID"];
				$fulfill_store_sid = $obj_json2["FULFILL_STORE_SID"];
				$fulfill_store_sbs_no = $obj_json2["FULFILL_STORE_SBS_NO"];
				$fulfill_store_no = $obj_json2["FULFILL_STORE_NO"];


				$mensaje = '[{"origin_application": "RSAMSONITE",
							"invn_sbs_item_sid": "'.$invn_sbs_item_sid.'",
							"fulfill_store_sid": "'.$fulfill_store_sid.'",
							"document_sid":"'.$sid.'",
							"fulfill_store_sbs_no":"'.$fulfill_store_sbs_no.'",
							"fulfill_store_no":"'.$fulfill_store_no.'",
							"quantity": 1,
							"item_type": 1
							}]';
				
				
				$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/item';
				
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
				"Auth-Session: $token",
				"Content-Type: application/json; charset=UTF-8",
				"Accept: application/json,version=2"
				],
				]);

				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);

				$json_base = $this->getVenta($sid,$ip); 
				$json_base = str_replace('"[]"','[]',$json_base);
				$json_base = str_replace('"[','[',$json_base);
				$json_base = strtolower(str_replace(']"',']',$json_base));
				$this->escribe_log("BuscaProducto",$json_base);

				if ($err) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
				} else {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json_base)), 200); 
				}

				
			}
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getBorrarProducto() 
	{  	

		try {
			$docsid =$_REQUEST['docsid'];
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			
			$token = $this->obtenerToken($ip); 
			$url = 'http://'.$ip.'/v1/rest/document/'.$docsid.'/item/'.$sid;
				
			$curl = curl_init();

			curl_setopt_array($curl, [
			CURLOPT_URL => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_ENCODING => "",
			CURLOPT_MAXREDIRS => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_CUSTOMREQUEST => "DELETE",
			CURLOPT_POSTFIELDS => $mensaje,
			CURLOPT_HTTPHEADER => [
			"Auth-Session: $token",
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
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json_base)), 200); 
			}
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getModificarCantidadProducto() 
	{  	

		try {
			$docsid =$_REQUEST['docsid'];
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			$cantidad =$_REQUEST['cantidad'];
			
			$mensaje = '[{
							"quantity": '.$cantidad.'
							}]';
							
			
			$token = $this->obtenerToken($ip); 
			$row_version = $this->obtieneRowversion("RPS.DOCUMENT_ITEM",$sid); 
			$url = 'http://'.$ip.'/v1/rest/document/'.$docsid.'/item/'.$sid.'?filter=row_version,eq,'.$row_version;
				
			$curl = curl_init();

			curl_setopt_array($curl, [
			CURLOPT_URL => $url,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_ENCODING => "",
			CURLOPT_MAXREDIRS => 10,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_CUSTOMREQUEST => "PUT",
			CURLOPT_POSTFIELDS => $mensaje,
			CURLOPT_HTTPHEADER => [
			"Auth-Session: $token",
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
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "cantidad modificada exitosamente")), 200); 
			}
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getCierraVentaNiubiz() 
	{  	
		/*el mensaje debe devolver
		estado --> el ok o error
		imprimir --> flag que imprime boleta debe ser "si"
		data --> base64 con el xml del dte
		*/	
		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			$serie =$_REQUEST['serie'];
			$folio =$_REQUEST['folio'];
			$mensaje =$_REQUEST['mensaje'];
			
			$this->escribe_log("CierraVenta", "************** getCierraVenta  ****************" );
			$this->escribe_log("CierraVenta", $sid);
			$this->escribe_log("CierraVenta", $ip);
			$this->escribe_log("CierraVenta", $mensaje);
			$imprimir = "si";
			$xml_dte = "";

			$json_data_pago = base64_decode($mensaje);
			$obj_data_pago  = json_decode($json_data_pago, true);
			
			$datos_cab_venta = $this->obtieneDatosCabVentaDTE($sid);
			$datos_det_venta = $this->obtieneDatosDetVentaDTE($sid);
			
			$obj_cab_venta = json_decode($datos_cab_venta, true);
			

			$obj_json2 = $obj_cab_venta[0];
			$rut_cliente =  $obj_json2["RUT_CLIENTE"];
			$nombre_cliente =  $obj_json2["NOMBRE_CLIENTE"];
			$id_usuario =  $obj_json2["ID_USUARIO"];
			$monto = $obj_json2["MONTO"];
			$num_tienda = $obj_json2["NUMERO_TIENDA"];
			
				$rdc_json_response = $obj_data_pago["json_response"];
				$rdc_datos_adquirencia = $rdc_json_response["datos_adquirencia"];
				
				
				$medio_pago = "";
				$rdc_medio_pago = $obj_data_pago["medio_pago"];  // "RDCCRE|VISA"

				$partes = explode('|', $rdc_medio_pago);

				$medio_pago = $partes[0]; // RDCCRE
				$marca      = $partes[1]; // VISA
				
				if($medio_pago == "RPSCRE"){
					$medio_pago = "RPSCRE";
				}else{
					$medio_pago = "RPSDEB";
				}		

				$mensaje = '[{"origin_application":"RSAMSONITE"
							 ,"taken":'.$monto.'
							 ,"document_sid":"'.$sid.'"
							 ,"creditAuth":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
							 ,"authorization_code":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
							 ,"eftdata0":"'.base64_encode($json_data_pago).'"
							 ,"tender_type":2
							 ,"tender_name":"'.$medio_pago.'"
							 ,"creditType":"'.$medio_pago.'"
							 ,"card_number":"'.str_replace("*","",$rdc_datos_adquirencia["NUM_TARJETA"]).'"
							 ,"card_type_name":"'.$marca.'"}]';
							
				$this->escribe_log("CierraVenta",$mensaje);
				$token = $this->obtenerToken($ip); 
				$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/tender/?sort=created_datetime,asc';
				$this->escribe_log("CierraVenta",$url);	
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
				"Auth-Session: $token",
				"Content-Type: application/json; charset=UTF-8",
				"Accept: application/json,version=2"
				],
				]);

				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);			
				$this->escribe_log("CierraVenta",$response);	
				
				if ($err) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
				} else {
					
						$mensaje2 = '[{
							"tracking_number":"' . $serie . '-' . $folio . '",
							"fiscal_document_number":"' . $folio . '",
							"customer_field":"' . $serie . '",
							"udf_clob1":"' . $folio . '",
							"comment2":"RSAMSONITE"
						}]';
								
					$this->escribe_log("CierraVenta",$mensaje2);
					$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
					$url2 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
					$this->escribe_log("CierraVenta",$url2);	
					$curl2 = curl_init();

					curl_setopt_array($curl2, [
					CURLOPT_URL => $url2,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "PUT",
					CURLOPT_POSTFIELDS => $mensaje2,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $token",
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json,version=2"
					],
					]);

					$response2 = curl_exec($curl2);
					$err2 = curl_error($curl2);
					curl_close($curl2);			
					$this->escribe_log("CierraVenta",$response2);
					if ($err2) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err2)), 200); 
					} else {
						$mensaje3 = '[{"status":4}]';
									
						$this->escribe_log("CierraVenta",$mensaje3);
						$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
						$url3 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
						$this->escribe_log("CierraVenta",$url3);	
						$curl3 = curl_init();

						curl_setopt_array($curl3, [
						CURLOPT_URL => $url3,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_ENCODING => "",
						CURLOPT_MAXREDIRS => 10,
						CURLOPT_TIMEOUT => 30,
						CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
						CURLOPT_SSL_VERIFYPEER => false,
						CURLOPT_CUSTOMREQUEST => "PUT",
						CURLOPT_POSTFIELDS => $mensaje3,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $token",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
						],
						]);

						$response3 = curl_exec($curl3);
						$err3 = curl_error($curl3);
						curl_close($curl3);			
						$this->escribe_log("CierraVenta",$response3);
						if ($err3) {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err3)), 200); 
						}else{
							
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'imprimir'=> "si",'folio'=> "$folio", "data" => "$xml_b64")), 200);
						}
					}
				}

			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getCierraVenta() 
	{  	
		/*el mensaje debe devolver
		estado --> el ok o error
		imprimir --> flag que imprime boleta debe ser "si"
		data --> base64 con el xml del dte
		*/	
		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			$mensaje =$_REQUEST['mensaje'];
			
			$this->escribe_log("CierraVenta", "************** getCierraVenta  ****************" );
			$this->escribe_log("CierraVenta", $sid);
			$this->escribe_log("CierraVenta", $ip);
			$this->escribe_log("CierraVenta", $mensaje);
			$imprimir = "si";
			$xml_dte = "";

			$json_data_pago = base64_decode($mensaje);
			$obj_data_pago  = json_decode($json_data_pago, true);
			
			$datos_cab_venta = $this->obtieneDatosCabVentaDTE($sid);
			$datos_det_venta = $this->obtieneDatosDetVentaDTE($sid);
			
			$obj_cab_venta = json_decode($datos_cab_venta, true);
			

			$obj_json2 = $obj_cab_venta[0];
			$rut_cliente =  $obj_json2["RUT_CLIENTE"];
			$nombre_cliente =  $obj_json2["NOMBRE_CLIENTE"];
			$id_usuario =  $obj_json2["ID_USUARIO"];
			$monto = $obj_json2["MONTO"];
			$num_tienda = $obj_json2["NUMERO_TIENDA"];
			
			$datos_tienda = $this->obtieneDatosTiendaDTE($num_tienda) ;

			$resp_dte = $this->emitirDTE("39",$rut_cliente,$nombre_cliente,$id_usuario, $monto,$datos_tienda,$datos_det_venta);
			
			$this->escribe_log("CierraVenta", $resp_dte);
			
			$explode_resp = explode("|", $resp_dte);

			if ($explode_resp[0] != "OK") {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $explode_resp[1])), 200); 
			} else {
				$folio = $explode_resp[1];
				$xml_b64 = $explode_resp[2];

				$rdc_datos_adquirencia = $obj_data_pago["datos_adquirencia"];
				
				$medio_pago = "";
				$rdc_medio_pago = $obj_data_pago["medio_pago"];
				if($rdc_medio_pago == "CREDITO"){
					$medio_pago = "RDCCRE";
				}else{
					$medio_pago = "RDCDEB";
				}		

				$mensaje = '[{"origin_application":"RSAMSONITE"
							 ,"taken":'.$monto.'
							 ,"document_sid":"'.$sid.'"
							 ,"creditAuth":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
							 ,"authorization_code":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
							 ,"eftdata0":"'.base64_encode($json_data_pago).'"
							 ,"tender_type":2
							 ,"tender_name":"'.$medio_pago.'"
							 ,"creditType":"'.$medio_pago.'"
							 ,"card_number":"'.str_replace("*","",$rdc_datos_adquirencia["NUM_TARJETA"]).'"
							 ,"card_type_name":"'.$medio_pago.'"}]';
							
				$this->escribe_log("CierraVenta",$mensaje);
				$token = $this->obtenerToken($ip); 
				$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/tender/?sort=created_datetime,asc';
				$this->escribe_log("CierraVenta",$url);	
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
				"Auth-Session: $token",
				"Content-Type: application/json; charset=UTF-8",
				"Accept: application/json,version=2"
				],
				]);

				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);			
				$this->escribe_log("CierraVenta",$response);	
				
				if ($err) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
				} else {
					$ted = $this->obtieneTED($xml_b64);
					
					$mensaje2 = '[{"tracking_number":"'.$folio.'"
								  ,"fiscal_document_number":"'.$folio.'"
								  ,"udf_clob1":"'.str_replace('"','\"',$ted).'"
								  ,"comment2":"RSAMSONITE"}]';
								
					$this->escribe_log("CierraVenta",$mensaje2);
					$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
					$url2 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
					$this->escribe_log("CierraVenta",$url2);	
					$curl2 = curl_init();

					curl_setopt_array($curl2, [
					CURLOPT_URL => $url2,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 30,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "PUT",
					CURLOPT_POSTFIELDS => $mensaje2,
					CURLOPT_HTTPHEADER => [
					"Auth-Session: $token",
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json,version=2"
					],
					]);

					$response2 = curl_exec($curl2);
					$err2 = curl_error($curl2);
					curl_close($curl2);			
					$this->escribe_log("CierraVenta",$response2);
					if ($err2) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err2)), 200); 
					} else {
						$mensaje3 = '[{"status":4}]';
									
						$this->escribe_log("CierraVenta",$mensaje3);
						$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
						$url3 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
						$this->escribe_log("CierraVenta",$url3);	
						$curl3 = curl_init();

						curl_setopt_array($curl3, [
						CURLOPT_URL => $url3,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_ENCODING => "",
						CURLOPT_MAXREDIRS => 10,
						CURLOPT_TIMEOUT => 30,
						CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
						CURLOPT_SSL_VERIFYPEER => false,
						CURLOPT_CUSTOMREQUEST => "PUT",
						CURLOPT_POSTFIELDS => $mensaje3,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $token",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
						],
						]);

						$response3 = curl_exec($curl3);
						$err3 = curl_error($curl3);
						curl_close($curl3);			
						$this->escribe_log("CierraVenta",$response3);
						if ($err3) {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err3)), 200); 
						}else{
							
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'imprimir'=> "si",'folio'=> "$folio", "data" => "$xml_b64")), 200);
						}
					}
				}

			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	
	private function getCierraVentaUrovo() 
	{  	
		/*el mensaje debe devolver
		estado --> el ok o error
		data --> base64 con el xml del dte
		*/	
		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			$mensaje =$_REQUEST['mensaje'];
			$folio = $this->obtenerFolioBBDD();
			
			$this->escribe_log("CierraVenta", "************** getCierraVenta  ****************" );
			$this->escribe_log("CierraVenta", $sid);
			$this->escribe_log("CierraVenta", $ip);
			$this->escribe_log("CierraVenta", $mensaje);
			$this->escribe_log("CierraVenta", $folio);
			$imprimir = "no"; /*la impresion se realiza desde el midleware*/
			$xml_dte = "";

			$json_data_pago = base64_decode($mensaje);
			$obj_data_pago  = json_decode($json_data_pago, true);
			
			
			$rdc_datos_adquirencia = $obj_data_pago["datos_adquirencia"];
			$medio_pago = "";
			$rdc_medio_pago = $obj_data_pago["medio_pago"];
			$monto = $obj_data_pago["total"];
			
			$json_smart = base64_decode($rdc_datos_adquirencia["LOG_SMART"]);
			$this->escribe_log("CierraVenta","*****************************************************************");	
			$this->escribe_log("CierraVenta",$rdc_datos_adquirencia["LOG_SMART"]);
			$this->escribe_log("CierraVenta",$json_smart);
			$this->escribe_log("CierraVenta","*****************************************************************");				
			$obj_smart  = json_decode($json_smart, true);
			
			$tender_type = "2";
			if($obj_smart["CARD_TYPE"]!= "1"){
				$medio_pago = "RPSDEB";
				$tender_type = "11";
			}else{
				$medio_pago = "RPSCRE";
				$tender_type = "2";
			}
			
			
			$mensaje = '[{"origin_application":"RSAMSONITE"
						 ,"taken":'.$monto.'
						 ,"document_sid":"'.$sid.'"
						 ,"creditAuth":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
						 ,"authorization_code":"'.$rdc_datos_adquirencia["COD_AUTO"].'"
						 ,"eftdata0":"'.$rdc_datos_adquirencia["LOG_SMART"].'"
						 ,"eftdata1":"'.$obj_smart["CARD_NAME"].'"
						 ,"eftdata2":"'.$obj_smart["BRAND_NAME"].'"
						 ,"tender_type":"'.$tender_type.'"
						 ,"tender_name":"'.$obj_smart["BRAND_NAME"].'"
						 ,"creditType":"'.$medio_pago.'"
						 ,"card_number":"'.substr($rdc_datos_adquirencia["NUM_TARJETA"],-4).'"
						 ,"card_type_name":"'.$medio_pago.'"}]';
						
			$this->escribe_log("CierraVenta",$mensaje);
			$token = $this->obtenerToken($ip); 
			$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/tender/?sort=created_datetime,asc';
			$this->escribe_log("CierraVenta",$url);	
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
			"Auth-Session: $token",
			"Content-Type: application/json; charset=UTF-8",
			"Accept: application/json,version=2"
			],
			]);

			$response = curl_exec($curl);
			$err = curl_error($curl);
			curl_close($curl);			
			$this->escribe_log("CierraVenta",$response);	
			
			if ($err) {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
			} else {
					$mensaje3 = '[{"status":4,"document_number": '.$folio.'}]';
									
					$this->escribe_log("CierraVenta",$mensaje3);
					$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
					$url3 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
					$this->escribe_log("CierraVenta",$url3);	
					$curl3 = curl_init();

						curl_setopt_array($curl3, [
						CURLOPT_URL => $url3,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_ENCODING => "",
						CURLOPT_MAXREDIRS => 10,
						CURLOPT_TIMEOUT => 30,
						CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
						CURLOPT_SSL_VERIFYPEER => false,
						CURLOPT_CUSTOMREQUEST => "PUT",
						CURLOPT_POSTFIELDS => $mensaje3,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $token",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
						],
						]);

					$response3 = curl_exec($curl3);
					$err3 = curl_error($curl3);
					curl_close($curl3);			
					$this->escribe_log("CierraVenta",$response3);
					if ($err3) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err3)), 200); 
					}else{
						
						$conn = $this->conectarDBOracle();
						$stid = oci_parse($conn, "	UPDATE REPORTUSER.TKPY_RS_PARAMETROS
													SET VALOR = VALOR + 1
													WHERE TIPO = 'FOLIO_RS'
													AND ACTIVO = 'S'
												 ");
				
						$r = oci_execute($stid);
						if (!$r) {
							$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
							$this->escribe_log("CierraVenta", $e['message']);
						}else{
							$mensaje3 = '[{"status":4,"document_number": '.$folio.'}]';
									
							$this->escribe_log("CierraVenta",$mensaje3);
							$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
							$url3 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
							$this->escribe_log("CierraVenta",$url3);	
							$curl3 = curl_init();

							curl_setopt_array($curl3, [
							CURLOPT_URL => $url3,
							CURLOPT_RETURNTRANSFER => true,
							CURLOPT_ENCODING => "",
							CURLOPT_MAXREDIRS => 10,
							CURLOPT_TIMEOUT => 30,
							CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
							CURLOPT_SSL_VERIFYPEER => false,
							CURLOPT_CUSTOMREQUEST => "PUT",
							CURLOPT_POSTFIELDS => $mensaje3,
							CURLOPT_HTTPHEADER => [
							"Auth-Session: $token",
							"Content-Type: application/json; charset=UTF-8",
							"Accept: application/json,version=2"
							],
							]);

							$response3 = curl_exec($curl3);
							$err3 = curl_error($curl3);
							curl_close($curl3);			
							$this->escribe_log("CierraVenta",$response3);
							if ($err3) {
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err3)), 200); 
							}else{
								$conn = $this->conectarDBOracle();
								$stid = oci_parse($conn, "	UPDATE RPS.PRISM_SEQUENCE
															SET previous_value = previous_value - 1
															WHERE STORE_SID IS NULL
															AND WORKSTATION_SID IS NULL
															AND SEQ_LEVEL = 0
															AND DOC_SEQ_TYPE = 0
															AND TENANT_SID IS NOT NULL
														 ");
						
								$r = oci_execute($stid);
								if (!$r) {
									$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
									$this->escribe_log("CierraVenta", $e['message']);
								}
								
								$conn = $this->conectarDBOracle();
								$stid = oci_parse($conn, "	UPDATE RPS.DOCUMENT
															SET CASHIER_LOGIN_NAME = EMPLOYEE1_LOGIN_NAME
															,CASHIER_FULL_NAME = EMPLOYEE1_FULL_NAME
															,employee1_sid = (select sid from RPS.employee where user_name = EMPLOYEE1_LOGIN_NAME)
															,cashier_sid = (select sid from RPS.employee where user_name = EMPLOYEE1_LOGIN_NAME)
															WHERE origin_application =  'RSAMSONITE'
															AND SID = $sid
														 ");
						
								$r = oci_execute($stid);
								if (!$r) {
									$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
									$this->escribe_log("CierraVenta", $e['message']);
								}
						
						
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'imprimir'=> "no",'folio'=> "$folio", "data" => "")), 200);
							}	
							
							
							
						}
					}	
			}	


		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}

	private function getCierraVentaRedeban() 
	{  	
		/*el mensaje debe devolver
		estado --> el ok o error
		data --> base64 con el xml del dte
		*/	
		try {
			$sid =$_REQUEST['sid'];
			$ip =$_REQUEST['ip'];
			$mensaje =$_REQUEST['mensaje'];
			
			$this->escribe_log("CierraVenta", "************** getCierraVenta  ****************" );
			$this->escribe_log("CierraVenta", $sid);
			$this->escribe_log("CierraVenta", $ip);
			$this->escribe_log("CierraVenta", $mensaje);
			$imprimir = "no"; /*la impresion se realiza desde el midleware*/
			$xml_dte = "";

			$json_data_pago = base64_decode($mensaje);
			$obj_data_pago  = json_decode($json_data_pago, true);
			
			/*PROCESO FACTURACIÓN */
			$resp_dte = $this->emitirDTERedeban($ip, $sid, "FACTURACION_DTE");
			
			$this->escribe_log("CierraVenta", $resp_dte);
			
			$explode_resp = explode("|", $resp_dte);

			/*RESPUESTA CON ERROR */
			if ($explode_resp[0] != "OK") {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $explode_resp[1])), 200); 
			} else {
				$folio = $explode_resp[1];
				$resp_dte = $explode_resp[2];
				$resp_dte_json = json_decode($resp_dte, true);

				$rdb_datos_adquirencia = $obj_data_pago["datos_adquirencia"];
				$rdb_medio_pago = $obj_data_pago["medio_pago"];
				$explode_medio_pago = explode("|", $rdb_medio_pago);
				
				$monto = $obj_data_pago["total"];

				$json_smart = base64_decode($rdb_datos_adquirencia["LOG_SMART"]);
				$this->escribe_log("CierraVenta","*****************************************************************");	
				$this->escribe_log("CierraVenta",$rdb_datos_adquirencia["LOG_SMART"]);
				$this->escribe_log("CierraVenta",$json_smart);
				$this->escribe_log("CierraVenta","*****************************************************************");				


					/*GENERA DATOS PARA DOCUMENT - TENDER */
					/*
					DATOS NECESARIOS PARA TENDER
					*/
					$eftdata0 = $rdb_datos_adquirencia['NUM_TARJETA'] ?? "";
					$eftdata1 = $rdb_datos_adquirencia['NUM_TARJETA'] ?? "";
					$eftdata2 = $explode_medio_pago[1] ?? "";
					$authorization_code = $rdb_datos_adquirencia["COD_AUTO"]  ?? "";
					$eftdata19 = $rdb_datos_adquirencia["NUM_OPER"] ?? "";
					$eftdata4 = $obj_data_pago["num_cuotas"] ?? "";

					$tipoTarjeta =  $explode_medio_pago[1] ?? "";

					$tender_name = $explode_medio_pago[0] ?? "";

					$card_type_name = $explode_medio_pago[1] ?? "";

					$eftdata3 = "Tarjeta de Débito";
					$tender_type = 11;

					if($tipoTarjeta  == "Credit"){
						$eftdata3 = "Tarjeta de Crédito";
						$tender_type = 2;
					}

					$mensaje = '[{"origin_application":"RSAMSONITE"
								,"taken":'.$monto.'
								,"document_sid":"'.$sid.'"
								,"creditAuth":"'.$authorization_code.'"
								,"authorization_code":"'.$authorization_code.'"
								,"eftdata0":"'.$eftdata0.'"
								,"eftdata1":"'.$eftdata1.'"
								,"eftdata2":"'.$eftdata2.'"
								,"eftdata3":"'.$eftdata3.'"
								,"eftdata4":"'.$eftdata4.'"
								,"eftdata19":"'.$eftdata19.'"
								,"tender_type":"'.$tender_type.'"
								,"tender_name":"'.$tender_name.'"
								,"card_type_name":"'.$card_type_name.'"}]';

					$this->escribe_log("CierraVenta",$mensaje);				
					$token = $this->obtenerToken($ip); 
					$url = 'http://'.$ip.'/v1/rest/document/'.$sid.'/tender/?sort=created_datetime,asc';
					$this->escribe_log("CierraVenta",$url);	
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
					"Auth-Session: $token",
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json,version=2"
					],
					]);
		
					$response = curl_exec($curl);
					$err = curl_error($curl);
					curl_close($curl);			
					$this->escribe_log("CierraVenta",$response);	
					
					if ($err) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
					} else {
						/*DATOS OBTENIDOS DE FACTURACION */
						$tracking_number = $resp_dte_json["datos_proceso"]["consecutivo_documento"] ?? "";
						$customer_field = "";
						$fiscal_document_number = "";

						$qr_code = $resp_dte_json["datos_proceso"]["qr_code"];
						$hash = $resp_dte_json["datos_proceso"]["hash"];
						$cufe = $resp_dte_json["datos_proceso"]["cufe"];

						$parteLongitud = ceil(strlen($cufe) / 4);
						$parte1 = substr($cufe, 0, $parteLongitud);
						$parte2 = substr($cufe, $parteLongitud, $parteLongitud);
						$parte3 = substr($cufe, $parteLongitud * 2, $parteLongitud);
						$parte4 = substr($cufe, $parteLongitud * 3);

						$tipo_cufe = $resp_dte_json["datos_proceso"]["tipo_cufe"];
						$nombre = $resp_dte_json["datos_proceso"]["nombre"];
						$fecha_respuesta = $resp_dte_json["datos_proceso"]["fecha_respuesta"];

						$comment2 = "RAPPIDSALE";

						if (!empty($tracking_number)) {
							$tracking_number =  str_replace("-", "", $tracking_number);
							$customer_field =  str_replace("-", "", $tracking_number);
							$fiscal_document_number = $resp_dte_json["datos_proceso"]["fiscal_document_number"];
						}

						
						$mensaje2 = '[{"tracking_number":"'.$tracking_number.'"
									,"fiscal_document_number":"'.$fiscal_document_number.'"
									,"customer_field":"'.$customer_field.'"
									,"udf_clob1":"'.$qr_code.'"
									,"custom0":"'.$parte1.'"
									,"custom1":"'.$parte2.'"
									,"custom2":"'.$parte3.'"
									,"custom3":"'.$parte4.'"
									,"udf_string2":"'.$hash.'"
									,"custom4":"'.$tipo_cufe.'"
									,"custom5":"'.$nombre.'"
									,"custom6":"'.$fecha_respuesta.'"
									,"comment2":"'.$comment2.'"}]';
									
						$this->escribe_log("CierraVenta",$mensaje2);
						$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
						$url2 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
						$this->escribe_log("CierraVenta",$url2);	
						$curl2 = curl_init();

						curl_setopt_array($curl2, [
						CURLOPT_URL => $url2,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_ENCODING => "",
						CURLOPT_MAXREDIRS => 10,
						CURLOPT_TIMEOUT => 30,
						CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
						CURLOPT_SSL_VERIFYPEER => false,
						CURLOPT_CUSTOMREQUEST => "PUT",
						CURLOPT_POSTFIELDS => $mensaje2,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $token",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
						],
						]);

						$response2 = curl_exec($curl2);
						$err2 = curl_error($curl2);
						curl_close($curl2);			
						$this->escribe_log("CierraVenta",$response2);
						if ($err2) {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err2)), 200); 
						} else {
							$mensaje3 = '[{"status":4}]';
										
							$this->escribe_log("CierraVenta",$mensaje3);
							$row_version = $this->obtieneRowversion("RPS.DOCUMENT",$sid); 
							$url3 = 'http://'.$ip.'/v1/rest/document/'.$sid.'?filter=row_version,eq,'.$row_version;
							$this->escribe_log("CierraVenta",$url3);	
							$curl3 = curl_init();

							curl_setopt_array($curl3, [
							CURLOPT_URL => $url3,
							CURLOPT_RETURNTRANSFER => true,
							CURLOPT_ENCODING => "",
							CURLOPT_MAXREDIRS => 10,
							CURLOPT_TIMEOUT => 30,
							CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
							CURLOPT_SSL_VERIFYPEER => false,
							CURLOPT_CUSTOMREQUEST => "PUT",
							CURLOPT_POSTFIELDS => $mensaje3,
							CURLOPT_HTTPHEADER => [
							"Auth-Session: $token",
							"Content-Type: application/json; charset=UTF-8",
							"Accept: application/json,version=2"
							],
							]);

							$response3 = curl_exec($curl3);
							$err3 = curl_error($curl3);
							curl_close($curl3);			
							$this->escribe_log("CierraVenta",$response3);
							if ($err3) {
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err3)), 200); 
							}else{
								
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'imprimir'=> "si",'folio'=> "$folio", "data_DTE" => "$resp_dte")), 200);
							}
						}
					}
				
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getModificarCantidadASN() 
	{  	

		try {
			$vousid =$_REQUEST['vousid'];
			$recvitem =$_REQUEST['recvitem'];
			$itemnote1 =$_REQUEST['itemnote1'];
			$qty =$_REQUEST['qty'];
			
			$query_update = "";
				if($qty >= 0 ){
					$query_update = "	update rps.vou_item
										set item_note1 = '$itemnote1'
										, qty = $qty
										, row_version = row_version + 1 
										where vou_sid= $vousid 
										and sid= $recvitem
											";
				}else{
					$query_update = "	update rps.vou_item
										set item_note1 = '$itemnote1'
										, row_version = row_version + 1 
										where vou_sid= $vousid 
										and sid= $recvitem
											";
				}	

				
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, $query_update);
		
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 500); 	
				}else {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'vendedor'=>"$full_name",  "msg" => "Proceso ejecutado exitosamente")), 200); 
				}
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 500);
		}				
	}
	
	private function getDocumentoHqUrl() {

		try {
            if ($_SERVER['REQUEST_METHOD'] != "POST")
            {  
                return $this->convertirJson($this->devolverError(1));  
            }else{

               
                    $url = $_GET['data'];
					$ip = $_GET['hostname'];
					$token = $this->obtenerToken($ip); 

					// Initialize cURL session
					$curl = curl_init();

					curl_setopt_array($curl, [
						CURLOPT_URL => $url,
						CURLOPT_RETURNTRANSFER => true,
						CURLOPT_CUSTOMREQUEST => "GET",
						CURLOPT_POSTFIELDS => $json,
						CURLOPT_HTTPHEADER => [
						"Auth-Session: $token",
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json,version=2"
						]
						]);
						
						$jsonResp = "";
						try{
							$jsonResp = curl_exec($curl);
							
						}catch(Exception $e2){
							$jsonResp = $e2->getMessage();						
						}
						
						$err = curl_error($curl);
						

						curl_close($curl);
					if ($err) {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $err)), 200); 
					} else {
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $jsonResp)), 200); 
					}
           		 }
       		 } catch (Exception $e) {
           	 $this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "error")), 200);
        	}  		
	}

	private function actualizaReporteX() {
		// Connect to Oracle database
		$conn = $this->conectarDBOracle();
	
		try {
			if ($_SERVER['REQUEST_METHOD'] != "POST") 
			{  
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(1)), 405);  
			}else if (!isset($_REQUEST['sid'])) {
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
			} else{
				$param1 = $_REQUEST['sid'];	
		
				if (!$param1) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Missing required parameter: sid")), 500); 
				}
		
				// Define the procedure call
				$sql = 'CALL RPS.TKPY_REPORT_XZ(:param1, :param2)';
				$stid = oci_parse($conn, $sql);
		
				// Bind input and output parameters
				oci_bind_by_name($stid, ':param1', $param1);
				
				// Use OCI_CLOB for large output
				$clob = oci_new_descriptor($conn, OCI_D_LOB);
				oci_bind_by_name($stid, ':param2', $clob, -1, OCI_B_CLOB);
		
				// Execute the procedure
				if (!oci_execute($stid, OCI_NO_AUTO_COMMIT)) {
					$error = oci_error($stid);
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $error['message'])), 500); 
				}
		
				// Retrieve the CLOB data
				$output = $clob->load();
				if (!$output) {
					$output = "No data returned from procedure.";
				}
		
				// Return response as JSON
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",  "msg" => $output)), 200); 

				// Commit transaction
				oci_commit($conn);
			}
		} catch (Exception $e) {
			// Handle errors
			echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
		} finally {
			// Free resources and close connection
			if (isset($clob)) {
				$clob->free();
			}
			if (isset($stid)) {
				oci_free_statement($stid);
			}
			oci_close($conn);
		}
	}

	private function actualizarReporteXML(){  
    try {
        // Leer el cuerpo JSON de la solicitud
        $input = json_decode(file_get_contents('php://input'), true);
		
		$reporte = $_GET['reportXmlChunks'];
		
        $sid = $input['sid'] ?? null;
        $reportXmlChunks = $input['reportXmlChunks'] ?? [];

        if (!$sid || empty($reportXmlChunks)) {
            $this->mostrarRespuesta($this->convertirJson(['estado' => "error", 'msg' => 'Parámetros faltantes o vacíos']), 400);
            return;
        }

        // Conectar a la base de datos
        $conn = $this->conectarDBOracle();


		// Limpiar el campo report_xml antes de comenzar la actualización
		$query_clear = "UPDATE rps.zout_control SET report_xml = NULL WHERE sid = :sid";
		$stid_clear = oci_parse($conn, $query_clear);
		oci_bind_by_name($stid_clear, ':sid', $sid);

		$r_clear = oci_execute($stid_clear, OCI_NO_AUTO_COMMIT);
		if (!$r_clear) {
			$e = oci_error($stid_clear);
			oci_rollback($conn); // Deshacer cambios en caso de error
			$this->mostrarRespuesta($this->convertirJson(['estado' => "error", 'msg' => $e['message']]), 500);
			return;
		}
		
        foreach ($reportXmlChunks as $chunk) {
            // Actualizar la base de datos concatenando cada fragmento
            $query_update = "
                    UPDATE rps.zout_control 
                    SET report_xml = NVL(report_xml, '') || :chunk 
                    WHERE sid = :sid ";
            $stid_update = oci_parse($conn, $query_update);
            oci_bind_by_name($stid_update, ':chunk', $chunk, -1);
            oci_bind_by_name($stid_update, ':sid', $sid);

            $r = oci_execute($stid_update, OCI_NO_AUTO_COMMIT);
            if (!$r) {
                $e = oci_error($stid_update);
                oci_rollback($conn); // Deshacer cambios en caso de error
                $this->mostrarRespuesta($this->convertirJson(['estado' => "error", 'msg' => $e['message']]), 500);
                return;
            }
        }

        // Confirmar los cambios después de procesar todos los fragmentos
        oci_commit($conn);

        $this->mostrarRespuesta($this->convertirJson(['estado' => "ok", 'msg' => "XML actualizado exitosamente"]), 200);
    } catch (Exception $e) {
        $this->mostrarRespuesta($this->convertirJson(['estado' => "error", 'msg' => $e->getMessage()]), 500);
    }
}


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

	private function obtieneSecuenciaARCA($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select dte.valor
										from rps.document d,reportuser.tkp_conf_dte_folio dte
										where d.sid = $sid
										and dte.workstation = d.workstation_name
										and dte.tipo_documento= to_number(substr(d.pos_flag1, 1, 3))
										");
							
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

	private function getFolioActual($flag) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select SERIE, FOLIO_ACTUAL
										from reportuser.TKP_CORRELATIVO_DTE
										where TIPO_DOC = '$flag'");
							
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

	private function getItemsDocFactura($sid){
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	SELECT 
				ITEM_POS,
				TO_CHAR(price, 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS PRECIO_UNITARIO,
				TO_CHAR((price - tax_amt), 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS PRECIO_UNITARIO_NETO,
				TO_CHAR(price * qty, 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS ORDEN_TOTAL,
				TO_CHAR(QTY, 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS QTY,
				TO_CHAR(PRICE, 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS PRICE,
				ALU,
				DESCRIPTION1,
				TO_CHAR(tax_amt * qty, 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS TAX_TOTAL,
				TO_CHAR((price * qty - tax_amt * qty), 'FM9999990D00', 'NLS_NUMERIC_CHARACTERS=.,') AS ORDEN_NETO_TOTAL
			FROM rps.document_item WHERE doc_sid = $sid ORDER BY ITEM_POS  asc");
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

	private function getDatosTiendaFactura($store_name) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT ADDRESS1 , ADDRESS2, ADDRESS3, UDF5_STRING FROM rps.store WHERE store_name = '$store_name'");
							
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
	
	private function getDatosFacturaARCA($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select to_number(substr(d.pos_flag1, 1, 3)) as TIPO_CBTE
										,substr(d.pos_flag1, 1, 3) as TIPO_CBTE_CAEA
										,nvl(c.info2,'96') as TIPO_DOC
										,replace(replace( nvl(c.info1,'99999999995'), '-', ''),'.', '') as NRO_DOC
										,nvl(c.first_name||' '||last_name,'') as NOMBRE_CLIENTE
										,(select address_1 ||' '||address_2||' '||address_3 from rps.customer_address where cust_sid = c.sid  and rownum = 1) as DOMICILIO_CLIENTE
										,nvl(c.ALTERNATE_ID2,'5') as CONDICION_IVA
										,'Los cambios se efectúan en los 30 días siguientes a la compra' as OBS_COMERCIALES
										,'147 número gratuito caba atención al consumidor' as OBS_GENERALES
										,'Contado' FORMA_PAGO
										,to_char(abs(d.transaction_total_amt - d.transaction_total_tax_amt), 'fm9999999990D00','nls_numeric_characters='',.''') as IMP_NETO
										,to_char(abs(d.transaction_total_tax_amt), 'fm9999999990D00','nls_numeric_characters='',.''') as IMP_IVA
										,to_char(abs(d.transaction_total_amt), 'fm9999999990D00','nls_numeric_characters='',.''') as IMP_TOTAL
										,to_char(abs(d.transaction_total_tax_amt), 'fm9999999990D00','nls_numeric_characters='',.''') as IMPORTE_IVA
										,d.ref_sale_sid 
										,d.workstation_name
										from rps.document d
										left outer join rps.customer c on  c.sid = d.bt_cuid  
										where d.sid = $sid
										");
							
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
	
	private function getDatosFacturaReferenciaARCA($sid, $sid_rpro9) 
	{  	
		$this->escribe_log("IntegracionARCA", "dentro de funcion");
		try {

			if($sid){
				$this->escribe_log("IntegracionARCA", "dentro del sid");
				$conn = $this->conectarDBOracleCms('10.30.66.80');
				$stid = oci_parse($conn, "	select to_number(substr(d.pos_flag1, 1, 3)) as CBTE_TIPO,
												to_number(substr(tracking_no, 1, instr(tracking_no, '-') - 1)) as CBTE_PUNTO_VTA,
												to_number(substr(tracking_no, instr(tracking_no, '-') + 1)) as CBTE_NRO,
												TO_CHAR(D.INVC_POST_DATE,'YYYYMMDD') as CBTE_FCH,
												replace(C.INFO1,'-','') CUIT
											from rps.document d,rps.customer c
											where d.sid = $sid
											and c.sid(+) = d.BT_CUID
											");
								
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
			}
			else{
				$this->escribe_log("IntegracionARCA", "Dentro de busqueda por rpro9");
				$jsonResponse = $this->getConfiguracionParamPRISM("IP_RPRO9");
				$config = json_decode($jsonResponse, true)[0];
				$conn = $this->conectarDBOracleRpro9($config['VALOR']);

				$this->escribe_log("IntegracionARCA", "ya realizo la conexion");
				//Query
				$stid = oci_parse($conn, "SELECT
								  TO_NUMBER(I.CUST_FLD) AS CBTE_PUNTO_VTA,
								  I.fiscal_doc_id  AS CBTE_NRO,
								  TO_CHAR(I.POST_DATE,'YYYYMMDD') AS CBTE_FCH,
								  REPLACE(NVL(C.CUST_ID, '99999995'), '-', '') AS CUIT,
								  CASE TO_CHAR(IU.UDF_1)
									WHEN 'Factura Elec A'   THEN 1
									WHEN 'Nota Elec A'      THEN 3
									WHEN 'Factura Elec B'   THEN 6
									WHEN 'Nota Elec B'      THEN 8
									WHEN 'Factura Manual A' THEN 901
									WHEN 'Nota Manual A'    THEN 903
									WHEN 'Factura Manual B' THEN 906
									WHEN 'Nota Manual B'    THEN 908
									ELSE NULL
								  END   AS CBTE_TIPO
								FROM CMS.INVOICE I
								LEFT JOIN CMS.CUSTOMER  C ON C.CUST_SID = I.CUST_SID 
								JOIN      INVC_UDF_V  IU ON IU.INVC_SID = I.INVC_SID 
								WHERE I.INVC_SID = $sid_rpro9 ");
				
				$this->escribe_log("IntegracionARCA", "antes de ejecutar query rpro9");
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					return "";	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					return $this->convertirJson($res); 
				}else{
					return "";	
				}


			}
			
			
		} catch (Exception $e) {
			return "";
		}			
	}
	
	private function getDetalleFacturaARCA($sid) 
	{  	

		try {
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, "	select di.qty QTY
											,'7' UMED
											,di.alu CODIGO
											,di.description1 DS 
											,to_char(abs(price - tax_amt), 'fm9999999990D00','nls_numeric_characters='',.''')   PRECIO
											,to_char(abs(price), 'fm9999999990D00','nls_numeric_characters='',.''')  IMPORTE
											,to_char(abs(tax_amt), 'fm9999999990D00','nls_numeric_characters='',.''')  IMP_IVA
											,5 IVA_ID
											from rps.document_item di
											where di.doc_sid = $sid
											");

				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 	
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
	
	private function verificaFolioBBDD($sid,$tipo_doc,$folio) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select d.tracking_no
										from rps.document d
										where d.sid <> $sid
										and to_number(substr(d.pos_flag1, 1, 3)) = $tipo_doc
										and d.fiscal_doc_no = $folio
										and d.status = 4
										");
							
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
	
	private function obtieneSecuenciaARCA_CAEA($sid) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select dte.id, dte.punto_venta,dte.caea, dte.valor
										from rps.document d,reportuser.tkp_conf_dte_folio_caea dte
										where d.sid = $sid
										and dte.workstation = d.workstation_name
										and dte.tipo_documento= substr(d.pos_flag1, 1, 3)
										and dte.activo = 'S'
										and sysdate between dte.fecha_inicial and fecha_final
										");
							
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
	
	private function verificaFolioBBDD_CAEA($sid,$tipo_doc,$folio) 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	select d.tracking_no
										from rps.document d
										where d.sid <> $sid
										and substr(d.pos_flag1, 1, 3) = $tipo_doc
										and d.fiscal_doc_no = $folio
										");
							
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

	private function getFacturaAFIP() {  	
		try {
			$sid =$_REQUEST['sid'];
			$sid_rpro9 = $_REQUEST['sid_rpro9'];
			
			$this->escribe_log("IntegracionARCA", "****************************************************************************************************");
			$this->escribe_log("IntegracionARCA", "SID = ".$sid);
			
			$jsonResponse = $this->getConfiguracionParamPRISM("ARCA_CUIT");
			$config = json_decode($jsonResponse, true)[0];
			$arca_cuit = $config['VALOR'];
			$this->escribe_log("IntegracionARCA", "ARCA_CUIT = ".$arca_cuit);
			
			$jsonResponse = $this->getConfiguracionParamPRISM("ARCA_CBU");
			$config = json_decode($jsonResponse, true)[0];
			$arca_cbu = $config['VALOR'];
			$this->escribe_log("IntegracionARCA", "ARCA_CBU = ".$arca_cbu);
			
			$jsonResponse = $this->getConfiguracionParamPRISM("ARCA_PUNTO_VENTA");
			$config = json_decode($jsonResponse, true)[0];
			$arca_punto_venta = $config['VALOR'];
			$this->escribe_log("IntegracionARCA", "PUNTO_VENTA = ".$arca_punto_venta);
			
			/*************************************************************************************************************************
			llenado de objeto factura para procesamiento (obtencion de folios y envio de dte)
			**************************************************************************************************************************/
			//Obtencion de datos de cabecera
			$jsonResponseFacturaARCA = $this->getDatosFacturaARCA($sid);
			
			if($jsonResponseFacturaARCA == ""){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos de cabecera para la Factura ARCA del sid $sid. Código de error: ARCA001" )), 200); 	
			}else{
				$this->escribe_log("IntegracionARCA", "json cabecera factura = ".$jsonResponseFacturaARCA);
				
				//obtencion de datos de detalle
				$jsonResponseDetalleFacturaARCA = $this->getDetalleFacturaARCA($sid);
				
				if($jsonResponseDetalleFacturaARCA == ""){
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del detalle para la Factura ARCA del sid $sid. Código de error: ARCA002" )), 200); 	
				}else{
					$this->escribe_log("IntegracionARCA", "json detalle factura = ".$jsonResponseDetalleFacturaARCA);
					
					//iteramos sobre el detalle de items para generar el objeto detalles
					$items =json_decode($jsonResponseDetalleFacturaARCA, true);
					$detalles = array();
					foreach ($items as &$item) {
						$detalles[] = array(
									'qty'      => (string)$item['QTY'],               // cantidad
									'umed'     => (string)$item['UMED'],                // unidad de medida
									'codigo'   => (string)$item['CODIGO'],
									'ds'       => (string)$item['DS'],
									'precio'   => (string)$item['PRECIO'],    // dos decimales, punto decimal
									'importe'  => (string)$item['IMPORTE'], // dos decimales, punto decimal
									'imp_iva'  => (string)$item['IMP_IVA'],
									'iva_id'   => (string)$item['IVA_ID'],
									'u_mtx'    => null,
									'cod_mtx'  => null,
									'despacho' => null,
									'dato_a'   => null,
									'dato_b'   => null,
									'dato_c'   => null,
									'dato_d'   => null,
									'dato_e'   => null,
									'bonif'    => null
								);
					
					}
					

					$configFacturaARCA = json_decode($jsonResponseFacturaARCA, true)[0];
					
					//verificamos si objeto cabecera tiene documentos asociados
					$asociados = array();
					$tipo_cbte = (string)$configFacturaARCA['TIPO_CBTE'];
					$cbte_nro = 0;
					
					$this->escribe_log("IntegracionARCA", "Sid rpro9 = ".$sid_rpro9);
					$this->escribe_log("IntegracionARCA", "Sid de referencia PRISM = ".$configFacturaARCA['REF_SALE_SID']);
					
					if($configFacturaARCA['REF_SALE_SID'] || $sid_rpro9){
						$this->escribe_log("IntegracionARCA", "Entrando a obtencion de referencia");
						$jsonResponseFacturaReferenciaARCA = $this->getDatosFacturaReferenciaARCA($configFacturaARCA['REF_SALE_SID'], $sid_rpro9);
						$this->escribe_log("IntegracionARCA", "json cabecera factura referencia= ".$jsonResponseFacturaReferenciaARCA);
						if($jsonResponseDetalleFacturaARCA == ""){
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del documento de referencia para la Factura ARCA del sid $sid. Código de error: ARCA003" )), 200); 	
						}else{
							$configReferencia = json_decode($jsonResponseFacturaReferenciaARCA, true)[0];
							
							if ($tipo_cbte === "203" || $tipo_cbte === "208") {
								$asociados[] = array(
									'cbte_nro'      => (string)$configReferencia['CBTE_NRO'],             
									'cbte_punto_vta'     => (string)$configReferencia['CBTE_PUNTO_VTA'],               
									'cbte_tipo'   => (string)$configReferencia['CBTE_TIPO'],
									'cbte_fch'   => (string)$configReferencia['CBTE_FCH'],
									'cuit'   => "$arca_cuit"
								);
							}else{
								$asociados[] = array(
									'cbte_nro'      => (string)$configReferencia['CBTE_NRO'],             
									'cbte_punto_vta'     => (string)$configReferencia['CBTE_PUNTO_VTA'],               
									'cbte_tipo'   => (string)$configReferencia['CBTE_TIPO'],
									'cbte_fch'   => NULL,
									'cuit'   => NULL
								);
							}	

						}	
					}
					
					
					
					
					$fecha_venc_pago = "";
					$opcionales = array();
					if ($tipo_cbte === "201" || $tipo_cbte === "206"|| $tipo_cbte === "203"|| $tipo_cbte === "208") {
						if ($tipo_cbte === "201" || $tipo_cbte === "206") {
							$fecha_venc_pago = date('Ymd'); 
							$opcionales[] = array(
							'opcional_id' => "2101", // CBU
							'valor' => "$arca_cbu"
							);
							$opcionales[] = array(
								'opcional_id' => "27", 
								'valor' => "SCA"
							);
						}	
						if ($tipo_cbte === "203" || $tipo_cbte === "208") {
							$opcionales[] = array(
							'opcional_id' => "22", // Condición de venta
							'valor' => (string)"3" // 1 = Contado, 2 = Crédito, etc. (consultar catálogo AFIP)
						);
						}
						
						/*
						$opcionales[] = array(
							'opcional_id' => "2102", // Alias CBU 
							'valor' => "mi.alias.cbu"
						);
						
						$opcionales[] = array(
							'opcional_id' => "2103", // CUIT del pagador
							'valor' => (string)$configFacturaARCA['NRO_DOC']
						);
						*/
						
						
						
					}	

					$factura = array(
								 'id' => (string)$sid,                     							// identificador único (obligatorio WSFEX)
								 'punto_vta' => (string)$arca_punto_venta,							// punto de venta asignado por ARCA para la caja en la que estamos trabajando
								 'tipo_cbte' => (string)$tipo_cbte, 								// corresponde al tipo de comprobante a realizar 1: FCA, 3:NCA, 6: FCB, 8: NCB es el NUMBER de los 3 primeros caracteres del POS_FLAG1
								 'cbte_nro' => $cbte_nro,               									// se llena mas adelante con el ultimo folio mas 1 (debe pasar el proceso de validacion)

								 'tipo_doc' => (string)$configFacturaARCA['TIPO_DOC'],      		// 96: DNI, 80: CUIT, 99: Consumidor Final
								 'nro_doc' => (string)$configFacturaARCA['NRO_DOC'],    			// Nro. de CUIT o DNI
								 
								 'fecha_cbte' => (string)date('Ymd'),   							// Formato AAAAMMDD
								 'fecha_serv_desde' => NULL,    							// competar si concepto > 1
								 'fecha_serv_hasta' => NULL,   	 							// competar si concepto > 1
								 'fecha_venc_pago' => (string)$fecha_venc_pago,     				// competar si concepto > 1
								 'concepto' => 1,               							// 1: Productos, 2: Servicios, 3/4: Ambos
								 'id_cond_iva'	=> (string)$configFacturaARCA['CONDICION_IVA'],	// 1:IVA Responsable Inscripto,5:Consumidor Final,6:Responsable Monotributo,4:IVA Sujeto Exento
								 'nombre_cliente' => (string)$configFacturaARCA['NOMBRE_CLIENTE'],
								 'domicilio_cliente' => (string)$configFacturaARCA['DOMICILIO_CLIENTE'],
								 'moneda_ctz' => 1,   										// 1 para pesos
								 'moneda_id' => 'PES',  									// 'PES': pesos argentinos, 'DOL': dolares (solo exportacion)
								 'obs_comerciales' => (string)$configFacturaARCA['OBS_COMERCIALES'],//   'Observaciones Comerciales, texto libre',
								 'obs_generales' => (string)$configFacturaARCA['OBS_GENERALES'], 	// 'Observaciones Generales, texto libre',
								 'forma_pago' => (string)$configFacturaARCA['FORMA_PAGO'],         	// Condicion de pago factura    
								 'incoterms' => '',                  						// solo exportacion
								 'id_impositivo' => '',    			 						// solo exportacion
			

								 // importes subtotales generales:
								 'imp_neto' => (string)$configFacturaARCA['IMP_NETO'],            	// neto gravado
								 'imp_op_ex' => '0.00',             						// operacioens exentas
								 'imp_tot_conc' => '0.00',          						// no gravado
								 'imp_iva' => (string)$configFacturaARCA['IMP_IVA'],              	// IVA liquidado
								 'imp_trib' => '0.00',              						// otros tributos
								 'imp_total' => (string)$configFacturaARCA['IMP_TOTAL'],            // total de la factura

								 // Datos devueltos por AFIP (completados luego al llamar al webservice):
								 'cae' => '',                       // ej. '61123022925855'
								 'fecha_vto' => '',                 // ej. '20110320'
								 'motivos_obs' => '',               // ej. '11'
								 'err_code' => '',                  // ej. 'OK'

								 'descuento' => 0,
								 'detalles' => $detalles,
								 'ivas' => array (
									  array(
										 'base_imp' =>  (string)$configFacturaARCA['IMP_NETO'],
										 'importe' => (string)$configFacturaARCA['IMPORTE_IVA'],
										 'iva_id' => 5,
									  ),
									),
								 'cbtes_asoc' => $asociados,	
								 'opcionales' => $opcionales,	
								 'permisos' => array (),
								 'datos' => array (),
							);
				
				
					/*************************************************************************************************************************
					logica para comparar numero de folio de ARCA (ex AFIP) con el registro de secuencia de la CAJA
					en caso que la secuencia no se encuentre registrada en la se tomara el valor entregado por ARCA y se creara el registro
					**************************************************************************************************************************/

					// Obtener el último número para este tipo de comprobante / punto de venta en la base de datos local
					$dte_ultimo_documento_local_bd =  $this->obtieneSecuenciaARCA($sid);
					$config_ultimo_documento_local = json_decode($dte_ultimo_documento_local_bd, true)[0];
					$dte_ultimo_documento_local = $config_ultimo_documento_local['VALOR'];
					
					$this->escribe_log("IntegracionARCA", "DTE_ULT_FOLIO_LOCAL = ".$dte_ultimo_documento_local);
					
					// Obtener el último número para este tipo de comprobante / punto de venta en el servicio de ARCA
					$curl = curl_init();
					
					$this->escribe_log("IntegracionARCA", "ejecutando url = ".'http://localhost:8089/TekappyWebApi/api/FactArgentina?puntoVenta='.$arca_punto_venta.'&tipoDoc='.$tipo_cbte);	
					curl_setopt_array($curl, array(
					  CURLOPT_URL => 'http://localhost:8089/TekappyWebApi/api/FactArgentina?puntoVenta='.$arca_punto_venta.'&tipoDoc='.$tipo_cbte,
					  CURLOPT_RETURNTRANSFER => true,
					  CURLOPT_ENCODING => '',
					  CURLOPT_MAXREDIRS => 10,
					  CURLOPT_TIMEOUT => 0,
					  CURLOPT_FOLLOWLOCATION => true,
					  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					  CURLOPT_CUSTOMREQUEST => 'GET',
					  CURLOPT_HTTPHEADER => array(
						'Content-Type: application/json'
					  ),
					));
					 
					$response = curl_exec($curl);
					curl_close($curl);
					$this->escribe_log("IntegracionARCA", "respuesta = ".$response);
					$folioActual = "";
					$data = json_decode($response, true);
					if ($data && isset($data['status']) && $data['status'] === "OK") {
						$folioActual = $data['folioActual'];
						$this->escribe_log("IntegracionARCA", "DTE_ULT_FOLIO_ARCA = ".$folioActual);
					} else {
						$this->escribe_log("IntegracionARCA", "No se pudo obtener el ultimo folio de ARCA");
					}
					
					// leo el ultimo numero de factura del archivo procesado (salida)
					if (!isset($folioActual) || trim($folioActual) === '') {
						$this->escribe_log("IntegracionARCA", "No se logró obtener correlativo de ARCA");
						$this->mostrarRespuesta(
							$this->convertirJson(array(
								'estado' => "error",
								"msg" => "El servicio de ARCA no se encuentra disponible, por favor intente más tarde."
							)),
							200
						);
						return;
					}
										
					
					$dte_ultimo_documento_arca = intval($folioActual);

					if ($dte_ultimo_documento_local == ""){
						//insertare en la BBDD local 
						$conn2 = $this->conectarDBOracle();
						$query = "INSERT INTO REPORTUSER.TKP_CONF_DTE_FOLIO
									(WORKSTATION, TIPO_DOCUMENTO, VALOR)
									VALUES (
										'".$configFacturaARCA['WORKSTATION_NAME']."',
										'".$configFacturaARCA['TIPO_CBTE']."',
										'".$dte_ultimo_documento_arca."'
									)";
 
						$this->escribe_log("IntegracionARCA", "query = ".$query);
						
						$stid = oci_parse($conn2, $query);
						$r = oci_execute($stid);
					}
						
					//valido que el ultimo numero entregado por ARCA sea el mismo que tengo en la BBDD
					if($dte_ultimo_documento_local != "" &&  $dte_ultimo_documento_local != $dte_ultimo_documento_arca){
						$this->escribe_log("IntegracionARCA", "Los correlativos no coinciden entre los registrados por ARCA($dte_ultimo_documento_arca) y el registrado en el sistema($dte_ultimo_documento_local).Por favor contacte a soporte.");
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Los correlativos no coinciden entre los registrados por ARCA($dte_ultimo_documento_arca) y el registrado en el sistema($dte_ultimo_documento_local).Por favor contacte a soporte." )), 200); 	
					}else{
						$cbte_nro = $dte_ultimo_documento_arca + 1;							
						//verifico que el folio entregado no exista previamente
						$jsonResponseFolioBBDD =  $this->verificaFolioBBDD($sid,$tipo_cbte,$cbte_nro); 
						if($jsonResponseFolioBBDD != ""){
							//si no es vacio es porque este folio ya esta asignado a otro documento
							$this->escribe_log("IntegracionARCA", "El correlativo ARCA($dte_ultimo_documento_arca) se encuentra registrado en otra venta. Por favor contacte a soporte.");
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El correlativo ARCA($dte_ultimo_documento_arca) se encuentra registrado en otra venta. Por favor contacte a soporte." )), 200); 	
						}else{			
							//todo OK con el control de folios se puede continuar con el proceso
							
							
							// Vuelvo a guardar el archivo json para actualizar el número de factura:
							$factura['cbt_desde'] = $cbte_nro;  // para WSFEv1
							$factura['cbt_hasta'] = $cbte_nro;  // para WSFEv1
							$factura['cbte_nro'] = $cbte_nro;   // para PDF
							
							
							$this->escribe_log("IntegracionARCA", "cbte_nro " . $cbte_nro);

							$jsonData = json_encode($factura);							
							$curl = curl_init();
 							$this->escribe_log("IntegracionARCA", "ejecutando url = ".'http://localhost:8089/TekappyWebApi/api/FactArgentina');	
							$this->escribe_log("IntegracionARCA", "mensaje enviado = ".$jsonData);	

							curl_setopt_array($curl, array(
							  CURLOPT_URL => 'http://localhost:8089/TekappyWebApi/api/FactArgentina',
							  CURLOPT_RETURNTRANSFER => true,
							  CURLOPT_ENCODING => '',
							  CURLOPT_MAXREDIRS => 10,
							  CURLOPT_TIMEOUT => 0,
							  CURLOPT_FOLLOWLOCATION => true,
							  CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
							  CURLOPT_CUSTOMREQUEST => 'POST',
							  CURLOPT_POSTFIELDS =>$jsonData,
							  CURLOPT_HTTPHEADER => array(
								'Content-Type: application/json',
								'Content-Length: ' . strlen($jsonData)
							  ),
							));
							 
							$response = curl_exec($curl);
							$this->escribe_log("IntegracionARCA", "respuesta = ".$response);	
							curl_close($curl);
							// Decodificar JSON
							$result =   json_decode($response, true);
							$this->escribe_log("IntegracionARCA", "respuesta json = ".$result);	
							$this->escribe_log("IntegracionARCA", " result[status] = ".$result['status']);	
							
							if ($result && isset($result['status']) && $result['status'] === 'OK') {
								$this->escribe_log("IntegracionARCA", "es OK");	
								$facturas[0]['cae'] = $result['cae'];
								$facturas[0]['fch_venc_cae'] = $result['vencimiento'];
							} else {
								$this->escribe_log("IntegracionARCA", "Error al generar Factura ".$result['descripcion']);
								$this->mostrarRespuesta($this->convertirJson(array('estado' => 'error','cae'=>'','folio'=>'',  "msg" => $result['err_msg'],  'obs' => $result['observacion'])), 200); 

							}
							
							$this->escribe_log("IntegracionARCA", "Voy a llenar los valores");							
							// Vuelvo a guardar el archivo json para actualizar el CAE y otros datos:
							$factura['cae'] = $facturas[0]['cae'];
							$factura['fecha_vto'] = $facturas[0]['fch_venc_cae'];
							//$factura['motivos_obs'] = $facturas[0]['motivos_obs'];
							//$factura['err_code'] = $facturas[0]['err_code'];
							//$factura['err_msg'] = $facturas[0]['err_msg'];

							$this->escribe_log("IntegracionARCA", "voy a ver si llega cae ". $facturas[0]['cae']);
							if (!$facturas[0]['cae']) {
								$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $facturas[0]['err_msg'].$facturas[0]['motivos_obs'])), 200); 	
							}else {
								/*Actualizo objeto Documento para conservar todos los valores retornados por el facturador*/
								$this->escribe_log("IntegracionARCA", "voy a armar el qr ");
								$qrData = [
									"ver"        => 1,
									"fecha"      => date('Y-m-d'),
									"cuit"       => $arca_cuit,
									"ptoVta"     => $factura['punto_vta'],
									"tipoCmp"    => $factura['tipo_cbte'],
									"nroCmp"     => $factura['cbte_nro'],
									"importe"    => $factura['imp_total'],
									"moneda"     => $factura['moneda_id'],
									"ctz"        => $factura['moneda_ctz'],
									"tipoDocRec" => $factura['tipo_doc'],
									"nroDocRec"  => $factura['nro_doc'],
									"tipoCodAut" => "E",
									"codAut"     => $facturas[0]['cae']
								];
								$this->escribe_log("IntegracionARCA", "voy a escribir el qr ");
								$jsonQr = json_encode($qrData, JSON_UNESCAPED_SLASHES);
								$base64Qr = base64_encode($jsonQr);
								$urlQr = 'https://www.arca.gob.ar/fe/qr/?p=' . $base64Qr;
								$tracking_no = str_pad($factura['punto_vta'], 4, '0', STR_PAD_LEFT) . '-' . str_pad($factura['cbte_nro'], 8, '0', STR_PAD_LEFT);
								$cust_field = $factura['punto_vta'];
								$fiscal_doc_no = $factura['cbte_nro'];
								$custom0 = $facturas[0]['cae'];
								$custom5 = $tracking_no;
								$custom1 = $factura['fecha_vto'];
								$date = DateTime::createFromFormat('Ymd', $custom1);
								$custom1 = $date->format('d-m-Y');
								$this->escribe_log("IntegracionARCA", "armando update ");
								//Actualizacion en tabla de control de folios
								$query_update = "	update REPORTUSER.TKP_CONF_DTE_FOLIO 
													set valor = $cbte_nro
													where WORKSTATION = (select workstation from rps.document where sid = $sid)
													and TIPO_DOCUMENTO = $tipo_cbte
												";

								$this->escribe_log("IntegracionARCA", "Update de la tabla TKP_CONF_DTE_FOLIO = ".$query_update);
								$conn = $this->conectarDBOracle();
								$stid = oci_parse($conn, $query_update);
								$r = oci_execute($stid);
								
								
								$query_update = "	update RPS.document 
													set created_datetime = sysdate
													,tracking_no = '$tracking_no'
													,cust_field = '$cust_field'
													,fiscal_doc_no = '$fiscal_doc_no'
													,udf_clob = '$urlQr'
													,custom0 = '$custom0'
													,custom1 = '$custom1'
													,custom5 = '$custom5'
													where SID = $sid
												";

								$this->escribe_log("IntegracionARCA", "Update de la tabla DOCUMENT = ".$query_update);
								$conn = $this->conectarDBOracle();
								$stid = oci_parse($conn, $query_update);
								
								$r = oci_execute($stid);
								if (!$r) {
									$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
									$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "La factura se genero correctamente pero ocurrio un error al cerrar la venta, por favor contactar a soporte.")), 200); 	
								}else {
									$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'cae'=>$facturas[0]['cae'],'folio'=>$factura['punto_vta'].'-'.$factura['cbte_nro'],  "msg" => $factura['err_msg'],  "obs" => $factura['motivos_obs'])), 200); 
								}
							}
								
						
						}
					}
						
				}			
			}
			
			
			
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getFacturaAFIP_CAEA() 
	{  	
		try {
			$sid =$_REQUEST['sid'];
			
			$this->escribe_log("IntegracionARCA_CAEA", "****************************************************************************************************");
			$this->escribe_log("IntegracionARCA_CAEA", "SID = ".$sid);
			
			$jsonResponse = $this->getConfiguracionParamPRISM("ARCA_CUIT");
			$config = json_decode($jsonResponse, true)[0];
			$arca_cuit = $config['VALOR'];
			$this->escribe_log("IntegracionARCA", "ARCA_CUIT = ".$arca_cuit);
			
			//Obtencion de datos de cabecera
			$jsonResponseFacturaARCA = $this->getDatosFacturaARCA($sid);
			
			if($jsonResponseFacturaARCA == ""){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos de cabecera para la Factura ARCA del sid $sid. Código de error: ARCA001" )), 200); 	
			}else{
				$this->escribe_log("IntegracionARCA_CAEA", "json cabecera factura = ".$jsonResponseFacturaARCA);
				$configFacturaARCA = json_decode($jsonResponseFacturaARCA, true)[0];
				$tipo_cbte = (string)$configFacturaARCA['TIPO_CBTE_CAEA'];
				
				// Obtener el último número para este tipo de comprobante / punto de venta en la base de datos local
				$dte_ultimo_documento_local_bd =  $this->obtieneSecuenciaARCA_CAEA($sid);
				$config_ultimo_documento_local = json_decode($dte_ultimo_documento_local_bd, true)[0];
				$dte_ultimo_documento_local_id = $config_ultimo_documento_local['ID'];
				$dte_ultimo_documento_local_punto_venta = $config_ultimo_documento_local['PUNTO_VENTA'];
				$dte_ultimo_documento_local_caea = $config_ultimo_documento_local['CAEA'];
				$dte_ultimo_documento_local_valor = $config_ultimo_documento_local['VALOR'];
				$dte_imp_iva = $config_ultimo_documento_local['IMP_IVA'];
				$dte_imp_total = $config_ultimo_documento_local['IMP_TOTAL'];
				$dte_tipo_doc = $config_ultimo_documento_local['TIPO_DOC'];
				$dte_nro_doc = $config_ultimo_documento_local['NRO_DOC'];
				
				$this->escribe_log("IntegracionARCA_CAEA", " PUNTO_VENTA = ".$dte_ultimo_documento_local_punto_venta.", CAEA = ".$dte_ultimo_documento_local_caea.", VALOR = ".$dte_ultimo_documento_local_valor );
				
				if(!$dte_ultimo_documento_local_caea){
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del CAEA. Código de error: ARCA004" )), 200); 	
				}else{	
					$cbte_nro = $dte_ultimo_documento_local_valor + 1;
					//verifico que el folio entregado no exista previamente
					$jsonResponseFolioBBDD =  $this->verificaFolioBBDD_CAEA($sid,$tipo_cbte,$cbte_nro); 
					if($jsonResponseFolioBBDD != ""){
						//si no es vacio es porque este folio ya esta asignado a otro documento
						$this->escribe_log("IntegracionARCA_CAEA", "El correlativo CAEA($cbte_nro) se encuentra registrado en otra venta. Por favor contacte a soporte.");
						$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "El correlativo CAEA($cbte_nro) se encuentra registrado en otra venta. Por favor contacte a soporte." )), 200); 	
					}else{	

				
						//Actualizacion en tabla de control de folios
						$query_update = "	update REPORTUSER.TKP_CONF_DTE_FOLIO_CAEA 
											set valor = $cbte_nro
											where ID = $dte_ultimo_documento_local_id
										";

						$this->escribe_log("IntegracionARCA_CAEA", "Update de la tabla TKP_CONF_DTE_FOLIO_CAEA = ".$query_update);
						$conn = $this->conectarDBOracle();
						$stid = oci_parse($conn, $query_update);
						$r = oci_execute($stid);
						
						$fecha = date('Ymd');
			
						$qrData = [
									"ver"        => 1,
									"fecha"      => date('Y-m-d'),
									"cuit"       => $arca_cuit,
									"ptoVta"     => $dte_ultimo_documento_local_punto_venta,
									"tipoCmp"    => $tipo_cbte,
									"nroCmp"     => $cbte_nro,
									"importe"    => $dte_imp_total,
									"moneda"     => 'PES',
									"ctz"        => '1',
									"tipoDocRec" => $dte_tipo_doc,
									"nroDocRec"  => $dte_nro_doc,
									"tipoCodAut" => "E",
									"codAut"     => $dte_ultimo_documento_local_caea
								];

								$jsonQr = json_encode($qrData, JSON_UNESCAPED_SLASHES);
								$base64Qr = base64_encode($jsonQr);
								$urlQr = 'https://www.arca.gob.ar/fe/qr/?p=' . $base64Qr;
								$tracking_no = str_pad($dte_ultimo_documento_local_punto_venta, 4, '0', STR_PAD_LEFT) . '-' . str_pad($cbte_nro, 8, '0', STR_PAD_LEFT);
								$cust_field = $dte_ultimo_documento_local_punto_venta;
								$fiscal_doc_no = $cbte_nro;
								$custom0 = $dte_ultimo_documento_local_caea;
								$custom1 = $fecha;
								$custom5 = $tracking_no;
								$date = DateTime::createFromFormat('Ymd', $custom1);
								$custom1 = $date->format('d-m-Y');
						
						
						$query_update = "	update RPS.document 
											set created_datetime = sysdate
											,tracking_no = '$tracking_no'
											,cust_field = '$cust_field'
											,fiscal_doc_no = '$fiscal_doc_no'
											,udf_clob = '$urlQr'
											,custom0 = '$custom0'
											,custom1 = '$custom1'
											,custom5 = '$custom5'
											where SID = $sid
										";

						$this->escribe_log("IntegracionARCA_CAEA", "Update de la tabla DOCUMENT = ".$query_update);
						$conn = $this->conectarDBOracle();
						$stid = oci_parse($conn, $query_update);
						
						$r = oci_execute($stid);
						if (!$r) {
							$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "La factura se genero correctamente pero ocurrio un error al cerrar la venta, por favor contactar a soporte.")), 200); 	
						}else {
							$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'cae'=>$dte_ultimo_documento_local_caea,'folio'=>$dte_ultimo_documento_local_punto_venta .'-'.$cbte_nro,  "msg" => "",  "obs" => "")), 200); 
						}
					}	
				}
				
			}	
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}

	private function getDatosDocumentoRefSovos($sid, $sid_rpro9) 
	{  	
		$this->escribe_log("IntegracionSovos", "dentro de funcion");
		try {

			if($sid){
				$this->escribe_log("IntegracionSovos", "Buscando datos en HQ");
				$conn = $this->conectarDBOracleCms('10.30.66.80');
				$stid = oci_parse($conn, "	select TRACKING_NO, 
											CUSTOM7,

											from rps.document
											where sid = $sid
											");
								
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
			}
			else{
				$this->escribe_log("IntegracionARCA", "Dentro de busqueda por rpro9");
				$jsonResponse = $this->getConfiguracionParamPRISM("IP_RPRO9");
				$config = json_decode($jsonResponse, true)[0];
				$conn = $this->conectarDBOracleRpro9($config['VALOR']);

				$this->escribe_log("IntegracionARCA", "ya realizo la conexion");
				//Query
				$stid = oci_parse($conn, "SELECT
								  TO_NUMBER(I.CUST_FLD) AS CBTE_PUNTO_VTA,
								  I.fiscal_doc_id  AS CBTE_NRO,
								  TO_CHAR(I.POST_DATE,'YYYYMMDD') AS CBTE_FCH,
								  REPLACE(NVL(C.CUST_ID, '99999995'), '-', '') AS CUIT,
								  CASE TO_CHAR(IU.UDF_1)
									WHEN 'Factura Elec A'   THEN 1
									WHEN 'Nota Elec A'      THEN 3
									WHEN 'Factura Elec B'   THEN 6
									WHEN 'Nota Elec B'      THEN 8
									WHEN 'Factura Manual A' THEN 901
									WHEN 'Nota Manual A'    THEN 903
									WHEN 'Factura Manual B' THEN 906
									WHEN 'Nota Manual B'    THEN 908
									ELSE NULL
								  END   AS CBTE_TIPO
								FROM CMS.INVOICE I
								LEFT JOIN CMS.CUSTOMER  C ON C.CUST_SID = I.CUST_SID 
								JOIN      INVC_UDF_V  IU ON IU.INVC_SID = I.INVC_SID 
								WHERE I.INVC_SID = $sid_rpro9 ");
				
				$this->escribe_log("IntegracionARCA", "antes de ejecutar query rpro9");
				$r = oci_execute($stid);
				if (!$r) {
					$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
					return "";	
				}
				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows  > 0)
				{
					return $this->convertirJson($res); 
				}else{
					return "";	
				}


			}
			
			
		} catch (Exception $e) {
			return "";
		}			
	}

	private function obtenerDireccionesCliente($documentSid) {
		try {
			$conexion = $this->conectarDBOracle();

			// Nueva query: se agrega JOIN con RPS.CUSTOMER para obtener INFO1 e INFO2
			$sql = "
				SELECT 
					cust.INFO1, 
					CASE 
						WHEN cust.INFO2 = 'PN' THEN CAST('1' AS NCHAR(1)) 
						ELSE cust.INFO2
					END AS INFO2, 
					addr.address_1, 
					addr.address_2, 
					addr.address_3
				FROM RPS.DOCUMENT doc
				JOIN RPS.CUSTOMER cust ON doc.bt_cuid = cust.SID
				JOIN RPS.CUSTOMER_ADDRESS addr ON cust.SID = addr.CUST_SID
				WHERE doc.SID = :sid
			";

			// Preparar y ejecutar
			$stmt = oci_parse($conexion, $sql);
			oci_bind_by_name($stmt, ":sid", $documentSid);
			oci_execute($stmt);

			// Guardar los resultados
			$resultados = [];
			while (($row = oci_fetch_assoc($stmt)) != false) {
				$resultados[] = $row;
			}

			oci_free_statement($stmt);

			return $resultados;
		} catch (Exception $e) {
			return ["error" => $e->getMessage()];
		}
	}

	private function getFacturaSovos(){
		try {
			$sid =$_REQUEST['sid'];
			$posflag =$_REQUEST['posflag'];
			$dni =$_REQUEST['dni'];
			$info2 =$_REQUEST['info2'];
			$cust_name =$_REQUEST['cust_name'];
			$cust_lastname =$_REQUEST['cust_lastname'];
			$cust_dir =$_REQUEST['cust_dir'];
			$monto_net =$_REQUEST['monto_net'];
			$tax_amt =$_REQUEST['tax_amt'];
			$monto_total =$_REQUEST['monto_total'];
			$monto_total_letras =$_REQUEST['monto_total_letras'];
			$store_name = $_REQUEST['store_name'];
			$store_zip = $_REQUEST['store_zip'];
			$emp_name = $_REQUEST['emp_name'];
			$version_wc = $_REQUEST['version_wc'];

			$monto_net = abs((float)$monto_net);
			$tax_amt = abs((float)$tax_amt);
			$monto_total = abs((float)$monto_total);

			//Datos nc
			$folio_nc = $_REQUEST['folio'];
			$fecha_nc = $_REQUEST['fecha_ref'];
			$posflag_num = $_REQUEST['posflag_num'];
			$posflag_nombre =  $_REQUEST['posflag_nombre'];
			$tipo_nc = '';
			$texto_nc = '';
			$re_nc = '';
			$clob_respuesta = '';


			$direcciones = $this->obtenerDireccionesCliente($sid);

			if (isset($direcciones["error"])) {
				echo "Error: " . $direcciones["error"];
				return;
			}

			// Ejemplo: mostrar las direcciones
			foreach ($direcciones as $dir) {
				$dni = $dir['INFO1'];
				$info2 = $dir['INFO2'];
				$cust_dir = $dir['ADDRESS_1'];
				$address2 = $dir['ADDRESS_2'];
				$address3 = $dir['ADDRESS_3'];
			}

			$contingencia = $_REQUEST['contingencia'];

			if($contingencia === 'false' ){
				if(trim($folio_nc) !== ''){
					$tipo_nc = '06';
					$texto_nc = 'Devolucion Total';
					$re_nc = 'RE|'.$folio_nc.'|'.$fecha_nc.'|'.$posflag_num.'|'.$posflag_nombre.'|';
				}
				
				$tipo_doc = substr($posflag, 0, 2);
				$mensajeExtra = '';
				
				$nombre_completo = $cust_name .' '.$cust_lastname;

				if (trim($nombre_completo) === '') {
					$nombre_completo = '-';
				}

				$resp_store =  $this->getDatosTiendaFactura($store_name);
				$resp_store_decode = json_decode($resp_store, true)[0];
				
				switch ($posflag) {
						case "01 Fact Tax Free":
							$re_nc = 'FP|FormaPago|Contado||';
							$codigo_sovos = '2106';
							$mensajeExtra = 'PESD|1|TAX FREE';
							$info2 = '7';
							break;
						case "01 Factura Elect.":
							$re_nc = 'FP|FormaPago|Contado||';
							$codigo_sovos = '0101';
							break;
						default:
							$codigo_sovos = '0101';
							break;
					}
				$horaActual = date('H:i:s');

				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "INICIANDO TRAMA PARA SID = ".$sid);
				$this->escribe_log("IntegracionSovos", "Tipo de documento = ".$posflag);

				if(trim($folio_nc) !== ''){
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$this->escribe_log("IntegracionSovos", "DATOS DE VENTA ORIGINAL");
					$this->escribe_log("IntegracionSovos", "Folio = ".$folio_nc);
					$this->escribe_log("IntegracionSovos", "Fecha = ".$fecha_nc);
					$this->escribe_log("IntegracionSovos", "Tipo de documento (numero) = ".$posflag_num);
					$this->escribe_log("IntegracionSovos", "Tipo de documento (nombre) = ".$posflag_nombre);
				}

				//CREACIÓN DE CABECERA
					
				$cabecera  = 'EN' . '|' . $tipo_doc . '|' . /*$serieActual .'-'. $folioActual*/'0' . '|' . $tipo_nc . '|' . $folio_nc . '|' . $texto_nc . '|'
				. date('Y-m-d') . '|' . 'PEN' . '|'
				. '20551938353' . '|' . '6' . '|' . 'SAMSONITE PERU S.A.C.' . '|' . 'SAMSONITE PERU S.A.C.' . '|'
				. (!empty($store_zip) ? $store_zip : '100000') . '|' . $resp_store_decode['ADDRESS1'] . '|'
				. $resp_store_decode['UDF5_STRING'] . '|' . $resp_store_decode['UDF5_STRING'] . '|' .$resp_store_decode['ADDRESS2'] . '|'
				. (!empty($dni) ? $dni : '0') . '|' . (!empty($info2) ? $info2 : '0') . '|'
				. $nombre_completo . '|'
				. (!empty($cust_dir) ? $cust_dir : '-') . '|'
				. number_format($monto_net, 2, '.', '')  . '|'
				. number_format($tax_amt, 2, '.', '') . '|'   // Tax_Amt
				. '0' . '|'   // MONTO DESCUENTO
				. '0' . '|'   // MONTO RECARGO
				. number_format($monto_total, 2, '.', '') . '|'
				. '' . '|' . '' . '|'
				. (!empty($dni) ? $dni : '0') . '|' . (!empty($info2) ? $info2 : '0') . '|'
				. '' . 'PE' . '|' . '' . '|||||' 
				. PHP_EOL
				. 'ENEX' . '|' . '2.1' . '|' . $codigo_sovos . '|' . '' . '|' . '' . '|' . '' . '|'
				. date('Y-m-d') . '|'
				. $horaActual . '|'
				. '0000' . '|' . number_format($monto_total, 2, '.', '') . '|'
				. PHP_EOL
				. 'DN|1|1000|' . trim($monto_total_letras) . ' NUEVOS SOLES|' . PHP_EOL;
				

				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "[CABECERA] = ".$cabecera);
				$this->escribe_log("IntegracionSovos", "**************************************************");

				$jsonResponseItemsDocFactura = $this->getItemsDocFactura($sid);
					
				if($jsonResponseItemsDocFactura == ""){
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del detalle para la Factura SOVOS del sid $sid" )), 200); 	
				}else{
					$this->escribe_log("IntegracionSovos", "[DETALLE] = ".$jsonResponseItemsDocFactura);
					$this->escribe_log("IntegracionSovos", "**************************************************");
					
					//iteramos sobre el detalle de items para generar el objeto detalles
					$items =json_decode($jsonResponseItemsDocFactura, true);
					$detalles = array();
					
					if ($posflag == '01 Fact Título Grat.') {
						
						foreach ($items as &$item) {	
						
							$total_qty += floatval($item['QTY']);
						
						
							$linea  = 'DE' . '|' . (string)$item['ITEM_POS'] . '|' 
							. number_format((string)$item['PRECIO_UNITARIO'], 2, '.', '') . '|'
							. 'NIU' . '|' . (string)$item['QTY'] . '|'
							. number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. (string)$item['ALU'] . '|'
							. '02' . '|'
							. '0' . '|'
							. number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. PHP_EOL
							. 'DEDI' . '|' . (string)$item['DESCRIPTION1'] . '|' . (string)$item['DESCRIPTION1'] . '|'
							. '' . '|' . '' . '|' . '' . '|' . '' . '|' . '' . '|' . '' . '|' . PHP_EOL
							. 'DEIM' . '|'
							. '0' . '|'
							. number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. number_format((string)$item['TAX_TOTAL'], 2, '.', '') . '|'
							. '18.00' . '|' . '' . '|' . '11' . '|' . '9996' . '|'
							. 'GRA' . '|' . 'FRE' . '|'
							. PHP_EOL;

							$cabecera .= $linea;
						}
						
						
					}else {

						foreach ($items as &$item) {	
						
							$total_qty += floatval($item['QTY']);
						
						
							$linea  = 'DE' . '|' . (string)$item['ITEM_POS'] . '|' 
							. number_format((string)$item['PRECIO_UNITARIO'], 2, '.', '') . '|'
							. 'NIU' . '|' . (string)$item['QTY'] . '|'
							. number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. (string)$item['ALU'] . '|'
							. '01' . '|'
							. number_format((string)$item['PRECIO_UNITARIO_NETO'], 2, '.', '') . '|'
							. '' . '|' . number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. '' . '|' . '' . '|' . '' . '|' . '' . '|'
							. PHP_EOL
							. 'DEDI' . '|' . (string)$item['DESCRIPTION1'] . '|' . (string)$item['DESCRIPTION1'] . '|'
							. '' . '|' . '' . '|' . '' . '|' . '' . '|' . '' . '|' . '' . '|' . PHP_EOL
							. 'DEIM' . '|'
							. number_format((string)$item['TAX_TOTAL'], 2, '.', '') . '|'
							. number_format((string)$item['ORDEN_NETO_TOTAL'], 2, '.', '') . '|'
							. number_format((string)$item['TAX_TOTAL'], 2, '.', '') . '|'
							. '18.00' . '|' . '' . '|' . '10' . '|' . '' . '|'
							. '1000' . '|' . 'IGV' . '|' . 'VAT' . '|'
							. PHP_EOL;

							$cabecera .= $linea;
						}
				    }
				}
				
				if ($posflag == '01 Fact Título Grat.') {

				$leyenda  = 'DI' . '|' . '0' . '|'
				. number_format($tax_amt, 2, '.', '') . '|'
				. '9996' . '|' . 'GRA' . '|' . 'FRE' . '|'
				. number_format($monto_net, 2, '.', '') . '|' . PHP_EOL
				//. 'PE|NumDoc|'. (!empty($dni) ? $dni : '0') .'' . PHP_EOL
				.$re_nc. PHP_EOL
				. 'PE|ValorIGV|18' . PHP_EOL
				. 'PE|PagWeb|asp403r.paperless.com.pe/comprobanteSamsonite/' . PHP_EOL
				. 'PE|NomSuc|'.$store_name.'' . PHP_EOL
				. 'PE|DirSuc1|'.$resp_store_decode['ADDRESS1'].'' . PHP_EOL
				. 'PE|DirSuc2|'.$resp_store_decode['ADDRESS2'].'' . PHP_EOL
				. 'PE|DirSuc3|'.$resp_store_decode['ADDRESS3'].'' . PHP_EOL
				. 'PE|NroCaja|1' . PHP_EOL
				. 'PE|HoraEmision|' . $horaActual . PHP_EOL
				. 'PE|Cajero|'.$emp_name.'' . PHP_EOL
				. 'PE|TotUnid|'.$total_qty.'' . PHP_EOL
				. 'PE|SubTotal|' . number_format($monto_net, 2, '.', '') . PHP_EOL
				. 'PE|Pagado|' . number_format($monto_total, 2, '.', '') . PHP_EOL
				. 'PE|Vuelto|0.00' . PHP_EOL
				. 'PES|MensajesAt' . PHP_EOL
				. 'PESD|1|********************************************************' . PHP_EOL .
				(!empty($mensajeExtra) ? $mensajeExtra . PHP_EOL : '') .
				'PESD|2|POLITICA DE CAMBIO Y DEVOLUCION DE PRODUCTO' . PHP_EOL .
				'PESD|3|Todo cambio de producto se efectuara presentando el' . PHP_EOL .
				'PESD|4|ticket original hasta 07 dias despues de la compra.' . PHP_EOL .
				'PESD|5|La mercaderia se debe encontrar en perfecto estado, con' . PHP_EOL .
				'PESD|6|etiqueta y empaque original' . PHP_EOL .
				'PESD|7|********************************************************' . PHP_EOL .
				'PESD|8|No realizamos reembolsos de dinero. Se proceder a' . PHP_EOL .
				'PESD|9|realizar una nota de credito que podra ser utilizada' . PHP_EOL .
				'PESD|10|hasta 03 meses despues, en cualquiera de nuetras' . PHP_EOL .
				'PESD|11|sucursales' . PHP_EOL .
				'PESD|12|********************************************************' . PHP_EOL .
				'PESD|13|La garantia se hara efectiva unicamente por defectos de' . PHP_EOL .
				'PESD|14|fabricacion en el plazo correspondiente a cada producto.' . PHP_EOL .
				'PESD|15|"Gracias por su compra"' . PHP_EOL .
				'PESD|16|Visitanos en : www.samsonite.pe' . PHP_EOL .
				'PESD|17|Siguenos en Faceboook: Samsonite America Latina' . PHP_EOL .
				'PESD|18|Para descargar su comprobante de pago, visitar:' . PHP_EOL .
				'PESD|19| http://asp403r.paperless.com.pe/comprobanteSamsonite/' . PHP_EOL .
				'PESD|20|********************************************************' . PHP_EOL .
				'PESD|21|DATOS DE SERVICIO TECNICO' . PHP_EOL .
				'PESD|22|Av. Encalada 1388, Of 505, Santiago de Surco, Lima' . PHP_EOL .
				'PESD|23|Telefonos 51 1 637 1502 | 51 1 637 1503' . PHP_EOL .
				'PESD|24|*******************************************************';
				
				}else{
				$leyenda  = 'DI' . '|' . number_format($tax_amt, 2, '.', '') . '|'
				. number_format($tax_amt, 2, '.', '') . '|'
				. '1000' . '|' . 'IGV' . '|' . 'VAT' . '|'
				. number_format($monto_net, 2, '.', '') . '|' . PHP_EOL
				//. 'PE|NumDoc|'. (!empty($dni) ? $dni : '0') .'' . PHP_EOL
				.$re_nc. PHP_EOL
				. 'PE|ValorIGV|18' . PHP_EOL
				. 'PE|PagWeb|asp403r.paperless.com.pe/comprobanteSamsonite/' . PHP_EOL
				. 'PE|NomSuc|'.$store_name.'' . PHP_EOL
				. 'PE|DirSuc1|'.$resp_store_decode['ADDRESS1'].'' . PHP_EOL
				. 'PE|DirSuc2|'.$resp_store_decode['ADDRESS2'].'' . PHP_EOL
				. 'PE|DirSuc3|'.$resp_store_decode['ADDRESS3'].'' . PHP_EOL
				. 'PE|NroCaja|1' . PHP_EOL
				. 'PE|HoraEmision|' . $horaActual . PHP_EOL
				. 'PE|Cajero|'.$emp_name.'' . PHP_EOL
				. 'PE|TotUnid|'.$total_qty.'' . PHP_EOL
				. 'PE|SubTotal|' . number_format($monto_net, 2, '.', '') . PHP_EOL
				. 'PE|Pagado|' . number_format($monto_total, 2, '.', '') . PHP_EOL
				. 'PE|Vuelto|0.00' . PHP_EOL
				. 'PES|MensajesAt' . PHP_EOL
				. 'PESD|1|********************************************************' . PHP_EOL .
				(!empty($mensajeExtra) ? $mensajeExtra . PHP_EOL : '') .
				'PESD|2|POLITICA DE CAMBIO Y DEVOLUCION DE PRODUCTO' . PHP_EOL .
				'PESD|3|Todo cambio de producto o devolución se efectuará presentando el ticket original hasta 30 días después de la compra.' . PHP_EOL .
				'PESD|4|La mercadería se debe encontrar en perfecto estado, con etiqueta y empaque original.' . PHP_EOL .
				'PESD|5|********************************************************' . PHP_EOL .
				'PESD|6|Visitanos en: www.samsonite.pe' . PHP_EOL .
				'PESD|7|Siguenos en Facebook: Samsonite Peru Latina' . PHP_EOL .
				'PESD|8|Para descargar su comprobante de pago, visitar:' . PHP_EOL .
				'PESD|9|http://asp403r.paperless.com.pe/comprobanteSamsonite/' . PHP_EOL .
				'PESD|10|********************************************************' . PHP_EOL .
				'PESD|11|DATOS DE SERVICIO TÉCNICO' . PHP_EOL .
				'PESD|12|'.$resp_store_decode['ADDRESS1'].''.$resp_store_decode['ADDRESS2'].'' . PHP_EOL .
				'PESD|13|Telefonos 51 1 637 1502 | 51 1 637 1503' . PHP_EOL .
				'PESD|14|*******************************************************';
					
				}

				$cabecera .= $leyenda;

				$jsonResponse = $this->getConfiguracionParamPRISM("NUMERO_CAJA");
				$config = json_decode($jsonResponse, true)[0];
				$ncaja = $config['VALOR'];
				
				
				$sData = '@**@2' .  "\t" . '0' .  "\t". '20551938353'. "\t" . $ncaja . "\t" . $tipo_doc . "\t" ;
				$sData = $sData . $cabecera .  "\t" . '1*@@*';
				$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA] = ".$sData);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "FIN DE TRAMA");
				$this->escribe_log("IntegracionSovos", "**************************************************");
				
				$this->escribe_txt("SOVOS".$sid, $sData);
				
				
				$this->escribe_log("IntegracionSovos", "Creando conexion con Socket");
						// ======= SOCKET (stream_socket_client) =======

					$jsonResponse = $this->getConfiguracionParamPRISM("SOCKET_IP");
					$config = json_decode($jsonResponse, true)[0];
					$host = $config['VALOR'];

					$jsonResponse = $this->getConfiguracionParamPRISM("SOCKET_PUERTO");
					$config = json_decode($jsonResponse, true)[0];
					$port = $config['VALOR'];

					try {
						$this->escribe_log("IntegracionSovos", "Conectando socket {$host}:{$port}");
						$respuesta = $this->sendToSocket($host, $port, $sData, 10);
						$this->escribe_log("IntegracionSovos", "Respuesta socket: " . $respuesta);

						// Verificar si la respuesta comienza con "0" (éxito)
						if (strpos($respuesta, "0") === 1 || strpos($respuesta, "0") === 0) {
							if (preg_match('/([A-Z]\d+)-(\d+)/i', $respuesta, $matches)) {
								$serie = strtoupper($matches[1]);
								$numero = preg_replace('/^0+/', '', $matches[2]); // elimina SOLO ceros a la izquierda

								if ($numero === '') {
									$numero = '0';
								}
								$serieActual = $serie;
								$folioActual = $numero;

								$partes_tab = explode("\t", $respuesta);

								$bloque = isset($partes_tab[3]) ? $partes_tab[3] : '';

								$partes_pipe = explode('|', $bloque);

								$datos = array_slice($partes_pipe, 0, 9);

								$clob_respuesta = implode('|', $datos);

								$sData3 = '@**@3' ."\t".'0'."\t" .'20551938353'."\t".$ncaja."\t".$tipo_doc."\t".$serieActual .'-'. $folioActual.'*@@*';
								$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA 3] = ".$sData3);
								$this->escribe_log("IntegracionSovos", "Conectando socket {$host}:{$port}");
								$respuesta = $this->sendToSocket($host, $port, $sData3, 10);
								$this->escribe_log("IntegracionSovos", "Respuesta socket: " . $respuesta);
							}
						}else{
							$this->mostrarRespuesta($this->convertirJson(['estado'=>'error','msg'=>'Respuesta del facturador : '.$respuesta]), 200);
						}
					} catch (\Throwable $e) {
						$this->escribe_log("IntegracionSovos", "Error socket: " . $e->getMessage());
						// si quieres abortar aquí, puedes devolver error; o continuar y registrar para retry.
						$this->mostrarRespuesta($this->convertirJson(['estado'=>'error','msg'=>'No fue posible comunicarse con el socket']), 200);
					}
		    }else{

				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "GENERANDO FACTURA DE CONTINGENCIA PARA EL FLAG  = ".$posflag. " del sid = ". $sid);

				$resp_folio_actual =  $this->getFolioActual($posflag);
				$resp_folio_actual_decode = json_decode($resp_folio_actual, true)[0];
				$folioActual = $resp_folio_actual_decode['FOLIO_ACTUAL'];
				$serieActual = $resp_folio_actual_decode['SERIE'];
				
				$cbte_nro_up = ((int)$folioActual) + 1;
				$query_update = " update REPORTUSER.TKP_CORRELATIVO_DTE 
					set FOLIO_ACTUAL = $cbte_nro_up
					where TIPO_DOC = '$posflag'
				";
				$this->escribe_log("IntegracionSovos", "**************************************************");
				
				$this->escribe_log("IntegracionSovos", "Update de la tabla TKP_CORRELATIVO_DTE  = ".$query_update);
				$conn = $this->conectarDBOracle();
				$stid = oci_parse($conn, $query_update);
				$r = oci_execute($stid);
			}

			$tracking = $serieActual .'-'. $folioActual;
			$fechaActual = date('Y-m-d');

			$partes = explode('|', $clob_respuesta);
			$tax_amt_trama = (float)$partes[4];
			$monto_total_trama = (float)$partes[5];

			$tax_amt_num = (float)$tax_amt;
			$monto_total_num = (float)$monto_total;

			// comparar con margen de 1
			$es_tax_igual = abs($tax_amt_num - $tax_amt_trama) <= 1;
			$es_total_igual = abs($monto_total_num - $monto_total_trama) <= 1;

			$cuadratura = '';

			// validar
			if ($es_tax_igual && $es_total_igual) {
				$cuadratura = 'CUADRADO FACTURADOR';
			} else {
				$cuadratura = 'DESCUADRADO FACTURADOR';
			}

			$query_update = "	update RPS.document
                            set created_datetime = sysdate
                            ,tracking_no = '$tracking'
                            ,cust_field = '$serieActual'
                            ,fiscal_doc_no = '$folioActual'
                            ,custom7 = '$fechaActual'
                            ,custom8 = '$cuadratura'
                            ,bt_address_line1 = '$cust_dir'
                            ,bt_address_line2 = '$address2'
                            ,bt_address_line3 = '$address3'
                            ,udf_clob = '$clob_respuesta'
							,udf3_float = $version_wc 
                            where SID = $sid
						";

			$this->escribe_log("IntegracionSovos", "Update de la tabla DOCUMENT = ".$query_update);
			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "FIN DE FACTURA");
			$this->escribe_log("IntegracionSovos", "**************************************************");
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, $query_update);

			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "La factura se genero correctamente pero ocurrio un error al cerrar la venta, por favor contactar a soporte.")), 200); 	
			}else {
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'folio'=>$tracking,  "msg" => 'ok',  "obs" => '')), 200); 
			}





			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "ok")), 200); 

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function retryFacturaSovos(){
		try {
			$sid = $_REQUEST['sid'];
			$sData = $_REQUEST['sData'];
			$ncaja = $_REQUEST['ncaja'];
			$tipo_doc = $_REQUEST['tipo_doc'];
			$folio = $_REQUEST['folio'];
			
			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "INICIANDO TRAMA DE REINTENTO PARA SID = ".$sid);
			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA] = ".$sData);
			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "FIN DE TRAMA");
			$this->escribe_log("IntegracionSovos", "**************************************************");
			
			$this->escribe_txt("SOVOS".$sid, $sData);
			
			
			$this->escribe_log("IntegracionSovos", "Creando conexion con Socket");
				// ======= SOCKET (stream_socket_client) =======

			$jsonResponse = $this->getConfiguracionParamPRISM("SOCKET_IP");
			$config = json_decode($jsonResponse, true)[0];
			$host = $config['VALOR'];

			$jsonResponse = $this->getConfiguracionParamPRISM("SOCKET_PUERTO");
			$config = json_decode($jsonResponse, true)[0];
			$port = $config['VALOR'];

			try {
				$this->escribe_log("IntegracionSovos", "Conectando socket {$host}:{$port}");
				$respuesta = $this->sendToSocket($host, $port, $sData, 10);
				$this->escribe_log("IntegracionSovos", "Respuesta socket: " . $respuesta);

				// Verificar si la respuesta comienza con "0" (éxito)
				if (strpos($respuesta, "0") === 1 || strpos($respuesta, "0") === 0) {
					if (preg_match('/([A-Z]\d+)-(\d+)/i', $respuesta, $matches)) {
						
						$sData3 = '@**@3' ."\t".'0'."\t" .'20551938353'."\t".$ncaja."\t".$tipo_doc."\t".$folio.'*@@*';
						$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA 3] = ".$sData3);
						$this->escribe_log("IntegracionSovos", "Conectando socket {$host}:{$port}");
						$respuesta = $this->sendToSocket($host, $port, $sData3, 10);
						$this->escribe_log("IntegracionSovos", "Respuesta socket: " . $respuesta);
					}
				}else{
					$this->mostrarRespuesta($this->convertirJson(['estado'=>'error','msg'=>'Respuesta del facturador : '.$respuesta]), 200);
				}
			} catch (\Throwable $e) {
				$this->escribe_log("IntegracionSovos", "Error socket: " . $e->getMessage());
				// si quieres abortar aquí, puedes devolver error; o continuar y registrar para retry.
				$this->mostrarRespuesta($this->convertirJson(['estado'=>'error','msg'=>'No fue posible comunicarse con el socket']), 200);
			}
		    
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok",'folio'=>$folio,  "msg" => 'ok',  "obs" => '')), 200); 
			

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}



	private function getItemsDocFacturaGD($sid){
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT 
				si.ITEM_POS,
				si.QTY,
				i.DESCRIPTION1,
				i.DESCRIPTION2
			FROM 
				rps.SLIP_ITEM si
			JOIN 
				rps.INVN_SBS_ITEM i 
				ON si.ITEM_SID = i.SID
			WHERE 
				si.SLIP_SID = $sid
			ORDER BY 
				si.ITEM_POS ASC");
							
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

	private function getItemsDocFacturaDevGD($sid){
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "SELECT 
				si.ITEM_POS,
				si.QTY,
				i.DESCRIPTION1,
				i.DESCRIPTION2
			FROM 
				rps.VOU_ITEM si
			JOIN 
				rps.INVN_SBS_ITEM i 
				ON si.ITEM_SID = i.SID
			WHERE 
				si.VOU_SID = $sid
			ORDER BY 
				si.ITEM_POS ASC");
							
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

	private function getFacturaSovosGD(){
		try {
			$sid = $_REQUEST['sid'];
			$cod_emisor =$_REQUEST['cod_emisor'];
			$zip_emisor = $_REQUEST['zip_emisor'];
			$dir_emisor = $_REQUEST['dir_emisor'];
			$cod_receptor =$_REQUEST['cod_receptor'];
			$zip_receptor = $_REQUEST['zip_receptor'];
			$dir_receptor = $_REQUEST['dir_receptor'];
			

			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "INICIANDO TRAMA PARA GD");
			$this->escribe_log("IntegracionSovos", "**************************************************");

			//OBTENCION DE CREDENCIALES
			$jsonResponse = $this->getConfiguracionParamPRISM("WS_USUARIO");
			$config = json_decode($jsonResponse, true)[0];
			$ws_usuario = $config['VALOR'];

			$jsonResponse = $this->getConfiguracionParamPRISM("WS_PASSWORD");
			$config = json_decode($jsonResponse, true)[0];
			$ws_password = $config['VALOR'];

			$this->escribe_log("IntegracionSovos", "[Datos de login] Usuario : " .$ws_usuario. " Password : " . $ws_password );

			$resp_folio_actual =  $this->getFolioActual("09");
			$resp_folio_actual_decode = json_decode($resp_folio_actual, true)[0];
			$folioActual = $resp_folio_actual_decode['FOLIO_ACTUAL'];
			$serieActual = $resp_folio_actual_decode['SERIE'];

			$tracking = $serieActual.'-'.$folioActual;
			$fechaActual = date('Y-m-d');
			$horaActual = date('H:i:s');
			$trama = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ws="http://ws.online.asp.core.paperless.cl">
				<soapenv:Header/>
				<soapenv:Body>
					<ws:OnlineGeneration>
						<!--Optional:-->
						<ws:ruc>20551938353</ws:ruc>
						<!--Optional:-->
						<ws:login>'.$ws_usuario.'</ws:login>
						<!--Optional:-->
						<ws:clave>'.$ws_password.'</ws:clave>
						<!--Optional:-->
						<ws:docTxt>EN|09|'.$tracking.'|'.$fechaActual.'|20551938353|6|SAMSONITE PERU S.A.C.|20551938353|6|SAMSONITE PERU S.A.C.||||04|TRASLADO ENTRE ESTABLECIMIENTOS DE LA MISMA EMPRESA|SUNAT_Envio_IndicadorTransbordoProgramado|1.000|KGM||'.$zip_emisor.'|'.$dir_emisor.'|'.$zip_receptor.'|'.$dir_receptor.'|||
ENEX|2.0|'.$horaActual.'|SUNAT_Envio||||'.$cod_emisor.'|20551938353|||'.$cod_receptor.'|20551938353||
CR||01|' . date('Y-m-d') . '|6|20499446161|TRANSOCEAN CARGO S.A.C.||10225684|1||GERARDO|PATINO EGOAVIL|Q10225684|||'. PHP_EOL;

			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "PRIMERA PARTE DE LA TRAMA PARA GD : ". $trama);
			$this->escribe_log("IntegracionSovos", "**************************************************");
			
			$jsonResponseItemsDocFactura = $this->getItemsDocFacturaGD($sid);
				
			if($jsonResponseItemsDocFactura == ""){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del detalle para la Factura SOVOS del sid $sid" )), 200); 	
			}else{
				$this->escribe_log("IntegracionSovos", "[DETALLE] = ".$jsonResponseItemsDocFactura);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				
				//iteramos sobre el detalle de items para generar el objeto detalles
				$items =json_decode($jsonResponseItemsDocFactura, true);
				$detalles = array();

				foreach ($items as &$item) {	
				
					$total_qty += floatval($item['QTY']);
				
					$linea  = 'DE|'.(string)$item['ITEM_POS'].'|'.(string)($item['QTY']).'|PZA|'.(string)$item['DESCRIPTION1'].'|'.(string)$item['DESCRIPTION2'].'|||'. PHP_EOL;

					$trama .= $linea;
				
				}
				$trama .= '</ws:docTxt>
							<!--Optional:-->
							<ws:tipoFoliacion>2</ws:tipoFoliacion>
							<!--Optional:-->
							<ws:tipoRetorno>3</ws:tipoRetorno>
						</ws:OnlineGeneration>
					</soapenv:Body>
					</soapenv:Envelope>';
				$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA] = ".$trama);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "FIN DE TRAMA");
				$this->escribe_log("IntegracionSovos", "**************************************************");

				// Inicializa cURL
				$curl = curl_init();

				curl_setopt_array($curl, array(
				CURLOPT_URL => 'http://localhost:8089/TekappyWebApi/api/FactPeru',
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => '',
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 0,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_CUSTOMREQUEST => 'POST',
				CURLOPT_POSTFIELDS => $trama,
				CURLOPT_HTTPHEADER => array(
					'Content-Type: text/xml; charset=utf-8',
					'Content-Length: ' . strlen($trama)
				),
				));

				// Ejecuta la petición
				$response = curl_exec($curl);
				$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
				$error = curl_error($curl);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "Respuesta FactPeru : ". $response);
				$this->escribe_log("IntegracionSovos", "Codigo HTTP : ". $httpCode);
				$this->escribe_log("IntegracionSovos", "Respuesta error : ". $error);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				curl_close($curl);
				// Muestra o guarda la respuesta
				if (curl_errno($curl)) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $curl)), 200);
				} else {
					$cbte_nro_up = ((int)$folioActual) + 1;
					$query_update = " update REPORTUSER.TKP_CORRELATIVO_DTE 
						set FOLIO_ACTUAL = $cbte_nro_up
						where TIPO_DOC = '09'";
					$this->escribe_log("IntegracionSovos", "**************************************************");
					
					$this->escribe_log("IntegracionSovos", "Update de la tabla TKP_CORRELATIVO_DTE  = ".$query_update);
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$conn = $this->conectarDBOracle();
					$stid = oci_parse($conn, $query_update);
					$r = oci_execute($stid);

					$query_update = "	update RPS.SLIP 
							set tracking_no = '$tracking' 
							where SID = $sid
						";

					$this->escribe_log("IntegracionSovos", "Update de la tabla slip = ".$query_update);
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$this->escribe_log("IntegracionSovos", "FIN DE FACTURA");
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$conn = $this->conectarDBOracle();
					$stid = oci_parse($conn, $query_update);

					$r = oci_execute($stid);


					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", 'folio'=>$tracking,  "msg" => $response)), 200);
				}

			}
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "ok")), 200); 

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function getFacturaSovosDevGD(){
		try {
			$sid = $_REQUEST['sid'];
			$cod_emisor =$_REQUEST['cod_emisor'];
			$zip_emisor = $_REQUEST['zip_emisor'];
			$dir_emisor = $_REQUEST['dir_emisor'];
			$cod_receptor =$_REQUEST['cod_receptor'];
			$zip_receptor = $_REQUEST['zip_receptor'];
			$dir_receptor = $_REQUEST['dir_receptor'];
			

			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "INICIANDO TRAMA PARA GD");
			$this->escribe_log("IntegracionSovos", "**************************************************");

			//OBTENCION DE CREDENCIALES
			$jsonResponse = $this->getConfiguracionParamPRISM("WS_USUARIO");
			$config = json_decode($jsonResponse, true)[0];
			$ws_usuario = $config['VALOR'];

			$jsonResponse = $this->getConfiguracionParamPRISM("WS_PASSWORD");
			$config = json_decode($jsonResponse, true)[0];
			$ws_password = $config['VALOR'];

			$this->escribe_log("IntegracionSovos", "[Datos de login] Usuario : " .$ws_usuario. " Password : " . $ws_password );

			$resp_folio_actual =  $this->getFolioActual("09");
			$resp_folio_actual_decode = json_decode($resp_folio_actual, true)[0];
			$folioActual = $resp_folio_actual_decode['FOLIO_ACTUAL'];
			$serieActual = $resp_folio_actual_decode['SERIE'];

			$tracking = $serieActual.'-'.$folioActual;
			$fechaActual = date('Y-m-d');
			$horaActual = date('H:i:s');
			$trama = '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ws="http://ws.online.asp.core.paperless.cl">
				<soapenv:Header/>
				<soapenv:Body>
					<ws:OnlineGeneration>
						<!--Optional:-->
						<ws:ruc>20551938353</ws:ruc>
						<!--Optional:-->
						<ws:login>'.$ws_usuario.'</ws:login>
						<!--Optional:-->
						<ws:clave>'.$ws_password.'</ws:clave>
						<!--Optional:-->
						<ws:docTxt>EN|09|'.$tracking.'|'.$fechaActual.'|20551938353|6|SAMSONITE PERU S.A.C.|20551938353|6|SAMSONITE PERU S.A.C.||||04|TRASLADO ENTRE ESTABLECIMIENTOS DE LA MISMA EMPRESA|SUNAT_Envio_IndicadorTransbordoProgramado|1.000|KGM||'.$zip_emisor.'|'.$dir_emisor.'|'.$zip_receptor.'|'.$dir_receptor.'|||
ENEX|2.0|'.$horaActual.'|SUNAT_Envio||||'.$cod_emisor.'|20551938353|||'.$cod_receptor.'|20551938353||
CR||01|' . date('Y-m-d') . '|6|20499446161|TRANSOCEAN CARGO S.A.C.||10225684|1||GERARDO|PATINO EGOAVIL|Q10225684|||'. PHP_EOL;

			$this->escribe_log("IntegracionSovos", "**************************************************");
			$this->escribe_log("IntegracionSovos", "PRIMERA PARTE DE LA TRAMA PARA GD : ". $trama);
			$this->escribe_log("IntegracionSovos", "**************************************************");
			
			$jsonResponseItemsDocFactura = $this->getItemsDocFacturaDevGD($sid);
				
			if($jsonResponseItemsDocFactura == ""){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "No se pudieron obtener los datos del detalle para la Factura SOVOS del sid $sid" )), 200); 	
			}else{
				$this->escribe_log("IntegracionSovos", "[DETALLE] = ".$jsonResponseItemsDocFactura);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				
				//iteramos sobre el detalle de items para generar el objeto detalles
				$items =json_decode($jsonResponseItemsDocFactura, true);
				$detalles = array();

				foreach ($items as &$item) {	
				
					$total_qty += floatval($item['QTY']);
				
					$linea  = 'DE|'.(string)$item['ITEM_POS'].'|'.(string)($item['QTY']).'|PZA|'.(string)$item['DESCRIPTION1'].'|'.(string)$item['DESCRIPTION2'].'|||'. PHP_EOL;

					$trama .= $linea;
				
				}
				$trama .= '</ws:docTxt>
							<!--Optional:-->
							<ws:tipoFoliacion>2</ws:tipoFoliacion>
							<!--Optional:-->
							<ws:tipoRetorno>3</ws:tipoRetorno>
						</ws:OnlineGeneration>
					</soapenv:Body>
					</soapenv:Envelope>';
				$this->escribe_log("IntegracionSovos", "[TRAMA COMPLETA] = ".$trama);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "FIN DE TRAMA");
				$this->escribe_log("IntegracionSovos", "**************************************************");

				// Inicializa cURL
				$curl = curl_init();

				curl_setopt_array($curl, array(
				CURLOPT_URL => 'http://localhost:8089/TekappyWebApi/api/FactPeru',
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => '',
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 0,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_CUSTOMREQUEST => 'POST',
				CURLOPT_POSTFIELDS => $trama,
				CURLOPT_HTTPHEADER => array(
					'Content-Type: text/xml; charset=utf-8',
					'Content-Length: ' . strlen($trama)
				),
				));

				// Ejecuta la petición
				$response = curl_exec($curl);
				$httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
				$error = curl_error($curl);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				$this->escribe_log("IntegracionSovos", "Respuesta FactPeru : ". $response);
				$this->escribe_log("IntegracionSovos", "Codigo HTTP : ". $httpCode);
				$this->escribe_log("IntegracionSovos", "Respuesta error : ". $error);
				$this->escribe_log("IntegracionSovos", "**************************************************");
				curl_close($curl);
				// Muestra o guarda la respuesta
				if (curl_errno($curl)) {
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $curl)), 200);
				} else {
					$cbte_nro_up = ((int)$folioActual) + 1;
					$query_update = " update REPORTUSER.TKP_CORRELATIVO_DTE 
						set FOLIO_ACTUAL = $cbte_nro_up
						where TIPO_DOC = '09'";
					$this->escribe_log("IntegracionSovos", "**************************************************");
					
					$this->escribe_log("IntegracionSovos", "Update de la tabla TKP_CORRELATIVO_DTE  = ".$query_update);
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$conn = $this->conectarDBOracle();
					$stid = oci_parse($conn, $query_update);
					$r = oci_execute($stid);

					$query_update = "	update RPS.VOUCHER 
							set tracking_no = '$tracking' 
							where SID = $sid
						";

					$this->escribe_log("IntegracionSovos", "Update de la tabla slip = ".$query_update);
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$this->escribe_log("IntegracionSovos", "FIN DE FACTURA");
					$this->escribe_log("IntegracionSovos", "**************************************************");
					$conn = $this->conectarDBOracle();
					$stid = oci_parse($conn, $query_update);

					$r = oci_execute($stid);


					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", 'folio'=>$tracking,  "msg" => $response)), 200);
				}

			}
			
			$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "ok")), 200); 

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}
	
	
	
	private function sendToSocket(string $host, int $port, string $payload, int $timeout = 30): string {
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$fp) {
        throw new \RuntimeException("Socket connect error ({$errno}): {$errstr}");
    }

    // timeouts de lectura/escritura
    stream_set_timeout($fp, $timeout);
    $bytes = fwrite($fp, $payload);
    if ($bytes === false || $bytes !== strlen($payload)) {
        fclose($fp);
        throw new \RuntimeException("Socket write failed (wrote {$bytes}/".strlen($payload).")");
    }

    // leer todo hasta EOF o timeout
    $response = '';
    while (!feof($fp)) {
        $chunk = fread($fp, 4096);
        if ($chunk === false) break;
        if ($chunk === '') {
            $info = stream_get_meta_data($fp);
            if ($info['timed_out'] ?? false) break;
        }
        $response .= $chunk;
    }
    fclose($fp);
    return $response;
}



	private function verificaSaldoEfectivo() 
	{  	
		try {
			$conn = $this->conectarDBOracle();
			$stid = oci_parse($conn, "	SELECT SUM(VISTA.TOTAL) SALDO_TOTAL,MIN(NVL((SELECT VALOR FROM REPORTUSER.TKP_CONFIGURACION_PRISM WHERE NOMBRE_CONFIGURACION = 'MONTO_MAXIMO_CAJAFUERTE' AND ACTIVO=1 AND ROWNUM = 1 ),0)) LIMITE
										FROM
										(SELECT NVL(SUM(TO_NUMBER(CUSTOM8)),0) TOTAL 
										FROM  RPS.DRAWER_EVENT 
										WHERE EVENT_TYPE = 2
										AND STATUS = 1
										AND CUSTOM9 IS NULL
										AND CUSTOM8 IS NOT NULL
										UNION
										SELECT SUM(TRANSACTION_TOTAL_AMT) TOTAL
										FROM RPS.DOCUMENT
										WHERE STATUS = 4
										AND TENDER_NAME = 'Efectivo'
										AND CREATED_DATETIME >= nvl((SELECT MAX(EVENT_DATETIME) FROM RPS.DRAWER_EVENT 
																	WHERE EVENT_TYPE = 2
																	AND STATUS = 3),sysdate-60)
										) VISTA
										");
							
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

	private function getValidacionSaldoCajaFuerte() 
	{  	
		try {
			//Obtencion Saldo en efectivo (depositos y efectivo del dia)
			$jsonResponseSaldo = $this->verificaSaldoEfectivo();
			$objetoSaldo = json_decode($jsonResponseSaldo, true)[0];
			$montoSaldo = $objetoSaldo['SALDO_TOTAL'];
			$montoLimite = $objetoSaldo['LIMITE'];
			
			
			if ($montoLimite == 0){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "" )), 200); 	
			}else{
				if($montoSaldo > $montoLimite){
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => "Se ha superado el límite máximo de efectivo en la tienda. Por favor registrar el depósito a banco." )), 200); 
				}else{
					$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => "" )), 200); 
				}			
			}		
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}
	
	private function getNiubizPayment(){
		try {
			$this->escribe_log("Niubiz_trx", "********************************* getNiubizPayment **************************************");

			$monto  = $_REQUEST['monto']  ?? null;
			$cuotas = $_REQUEST['cuotas'] ?? null;

			$this->escribe_log("Niubiz_trx", "Enviando monto: " . print_r($monto, true));
			$this->escribe_log("Niubiz_trx", "Enviando cuotas: " . print_r($cuotas, true));

			// Validaciones básicas
			if ($monto === null || $monto === '' || !is_numeric($monto)) {
				$this->mostrarRespuesta($this->convertirJson(['estado' => 'error', 'msg' => 'Monto inválido']), 200);
				return;
			}

			$monto = (float)$monto;

			// Construcción segura del body
			$payload = [
				'amount' => $monto
			];

			if (!empty($cuotas) && is_numeric($cuotas) && (int)$cuotas > 0) {
				$payload['installments'] = (int)$cuotas;
			}

			$mensaje = json_encode($payload, JSON_UNESCAPED_UNICODE);

			$url = 'http://tekappyprueba01:8081/pcl/sale';
			$this->escribe_log("Niubiz_trx", "URL --> " . $url);
			$this->escribe_log("Niubiz_trx", "MENSAJE (BODY) --> " . $mensaje);

			$curl = curl_init();
			curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 300,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,

				// OJO: si es HTTP no sirve, si fuera HTTPS esto desactiva validación.
				CURLOPT_SSL_VERIFYPEER => false,

				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $mensaje,
				CURLOPT_HTTPHEADER => [
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json"
				],
			]);

			$response  = curl_exec($curl);
			$curlErr   = curl_error($curl);
			$httpCode  = curl_getinfo($curl, CURLINFO_HTTP_CODE);
			curl_close($curl);

			$this->escribe_log("Niubiz_trx", "HTTP_CODE --> " . $httpCode);
			$this->escribe_log("Niubiz_trx", "RESPONSE --> " . $response);

			if ($response === false) {
				$this->escribe_log("Niubiz_trx", "CURL_ERROR --> " . $curlErr);
				$this->mostrarRespuesta($this->convertirJson(['estado' => 'error', 'msg' => 'Error cURL: ' . $curlErr]), 200);
				return;
			}

			$json = json_decode($response, true);

			if (json_last_error() !== JSON_ERROR_NONE) {
				$this->escribe_log("Niubiz_trx", "JSON_DECODE_ERROR --> " . json_last_error_msg());
				$this->mostrarRespuesta($this->convertirJson(['estado' => 'error', 'msg' => 'Respuesta no es JSON válido', 'raw' => $response]), 200);
				return;
			}

			// Si tu backend usa statusCode como error:
			if (isset($json['statusCode'])) {
				$this->mostrarRespuesta($this->convertirJson(['estado' => 'error', 'msg' => $json['response'] ?? $json]), 200);
				return;
			}

			// Alternativa: si HTTP != 200 lo tratamos como error
			if ($httpCode >= 400) {
				$this->mostrarRespuesta($this->convertirJson(['estado' => 'error', 'msg' => $json]), 200);
				return;
			}

			$this->mostrarRespuesta($this->convertirJson(['estado' => 'ok', 'msg' => $json]), 200);

		} catch (Exception $e) {
			$this->escribe_log("Niubiz_trx", "EXCEPCION --> " . $e->getMessage());
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function getNiubizCancelPayment()
	{
		try {

			$this->escribe_log("Niubiz_Anulacion","*********************************** getNiubizCancelPayment ************************************");

			$monto      = $_REQUEST['monto'] ?? null;
			$voucher_no = $_REQUEST['vouNo'] ?? null;

			$this->escribe_log("Niubiz_Anulacion","monto = ".$monto);
			$this->escribe_log("Niubiz_Anulacion","vouNo = ".$voucher_no);

			$fecha = date("Ymd");
			$hora  = date("His");

			// ================================
			// 1) VOID (ANULACION) NIUBIZ
			// ================================
			$mensajeVoid = '{
				"amount": ' . $monto . ',
				"voucherNumber": ' . $voucher_no . '
			}';

			$urlVoid = 'http://tekappyprueba01:8081/pcl/void';
			
			$this->escribe_log("Niubiz_Anulacion","mensaje = ".$mensajeVoid);
			$this->escribe_log("Niubiz_Anulacion","url = ".$urlVoid);

			$curl = curl_init();
			curl_setopt_array($curl, [
				CURLOPT_URL => $urlVoid,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 300,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $mensajeVoid,
				CURLOPT_HTTPHEADER => [
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json"
				],
			]);

			$responseVoid = curl_exec($curl);
			$errVoid      = curl_error($curl);
			curl_close($curl);

			$this->escribe_log("Niubiz_Anulacion","RESPONSE ANULACION --> ".$responseVoid);

			if ($errVoid) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg'    => 'Error CURL void: ' . $errVoid
				]), 200);
				return;
			}

			$jsonVoid = json_decode($responseVoid, true);
			if (!is_array($jsonVoid)) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg'    => 'Respuesta void no es JSON válido',
					'raw'    => $responseVoid
				]), 200);
				return;
			}

			// ================================
			// 2) SOLO IMPRIMIR SI EXISTE voucherMerchant
			// ================================
			$voucherMerchant = trim((string)($jsonVoid['voucherMerchant'] ?? ''));

			if ($voucherMerchant !== '') {

				// ================================
				// 3) FLUJO DE IMPRESION
				// ================================
				$jsonResponse = $this->getConfiguracionParamPRISM("IMPRESORA_EXTERNA");
				$config = json_decode($jsonResponse, true)[0];

				$mensajePrint = '{
					"report": "' . $voucherMerchant . '",
					"printerName": "' . $config['VALOR'] . '",
					"storeCode": "",
					"caja": "",
					"cortar": true
				}';

				$urlPrint = 'http://tekappyprueba01:8089/TekappyWebApi/api/Impresion';
				$this->escribe_log("Niubiz_Anulacion","URL IMPRESION --> ".$urlPrint);
				$this->escribe_log("Niubiz_Anulacion","MENSAJE --> ".$mensajePrint);

				$curl = curl_init();
				curl_setopt_array($curl, [
					CURLOPT_URL => $urlPrint,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 300,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $mensajePrint,
					CURLOPT_HTTPHEADER => [
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json"
					],
				]);

				$response1 = curl_exec($curl);
				$err1      = curl_error($curl);
				$httpCode1 = curl_getinfo($curl, CURLINFO_HTTP_CODE);
				$this->escribe_log("Niubiz_Anulacion","PRINT#1 HTTP_CODE --> ".$httpCode1);
				$this->escribe_log("Niubiz_Anulacion","PRINT#1 ERR --> ".$err1);
				$this->escribe_log("Niubiz_Anulacion","PRINT#1 RESPONSE --> ".$response1);
				
				$response2 = curl_exec($curl);
				$err2      = curl_error($curl);
				$httpCode2 = curl_getinfo($curl, CURLINFO_HTTP_CODE);
				
				$this->escribe_log("Niubiz_Anulacion","PRINT#2 HTTP_CODE --> ".$httpCode2);
				$this->escribe_log("Niubiz_Anulacion","PRINT#2 ERR --> ".$err2);
				$this->escribe_log("Niubiz_Anulacion","PRINT#2 RESPONSE --> ".$response2);
				
				curl_close($curl);

				
			
				$this->escribe_log("Niubiz_Anulacion","RESPONSE --> ".$responsePrint);

				if ($errPrint) {
					$this->mostrarRespuesta($this->convertirJson([
						'estado' => 'error',
						'msg'    => 'Error CURL impresión: ' . $errPrint
					]), 200);
					return;
				}

				$jsonPrint = json_decode($responsePrint, true); // json respuesta impresora
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'ok',
					'msg'    => $jsonPrint
				]), 200);
				return;

			} else {
				// No imprime, pero devuelve OK con la respuesta del void
				$this->escribe_log("Niubiz_Anulacion","No imprime: voucherMerchant no existe o viene vacío");
			}

			// ================================
			// 4) RESPUESTA FINAL (SIN IMPRESION)
			// ================================
			if (isset($jsonVoid['statusCode'])) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg'    => $jsonVoid['response'] ?? $jsonVoid
				]), 200);
			} else {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'ok',
					'msg'    => $jsonVoid
				]), 200);
			}

		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function getNiubizReport()
	{
		try {

			$this->escribe_log("Niubiz_Reporte","*********************************** getNiubizReport ************************************");

			$operacion = $_REQUEST['operacion'] ?? null;
			$tipo = $_REQUEST['tipo'] ?? null;

			$this->escribe_log("Niubiz_Reporte","tipo de reporte = ".$tipo);
			$this->escribe_log("Niubiz_Reporte","tipo de operacion = ".$operacion);

			if($operacion == "report"){
				$payload = [
					'reportType' => $tipo
				];
				$mensajeVoid = json_encode($payload, JSON_UNESCAPED_UNICODE);
			}else{
				$mensajeVoid = '';
			}

			$urlVoid = 'http://tekappyprueba01:8081/pcl/'.$operacion;
			
			$this->escribe_log("Niubiz_Reporte","mensaje = ".$mensajeVoid);
			$this->escribe_log("Niubiz_Reporte","url = ".$urlVoid);

			$curl = curl_init();
			
			if($operacion == "report"){
				curl_setopt_array($curl, [
					CURLOPT_URL => $urlVoid,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 300,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $mensajeVoid,
					CURLOPT_HTTPHEADER => [
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json"
					],
				]);

			}else{
				curl_setopt_array($curl, [
					CURLOPT_URL => $urlVoid,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 300,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "GET",
				]);
			}

			

			$responseVoid = curl_exec($curl);
			$errVoid      = curl_error($curl);
			curl_close($curl);

			$this->escribe_log("Niubiz_Reporte","RESPONSE REPORTE --> ".$responseVoid);

			if ($errVoid) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg'    => 'Error CURL reporte: ' . $errVoid
				]), 200);
				return;
			}

			$json = json_decode($responseVoid, true);
			if (!is_array($json)) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg'    => 'Respuesta reporte no es JSON válido',
					'raw'    => $response
				]), 200);
				return;
			}

			
			if(isset($json['statusCode'])){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $json['response'])), 200); 
			}else if($operacion == "report" || $operacion == "init"){

				$jsonResponse = $this->getConfiguracionParamPRISM("IMPRESORA_EXTERNA");
				$config = json_decode($jsonResponse, true)[0];

				$mensaje = '{
					"report": "'.$json['report'].'",
					"printerName": "'.$config['VALOR'].'",
					"storeCode": "",
					"caja": "",
					"cortar": true
				}';

				$url = 'http://tekappyprueba01:8089/TekappyWebApi/api/Impresion';	
				
				$this->escribe_log("Niubiz_Reporte","URL --> ".$url);
				$this->escribe_log("Niubiz_Reporte","MENSAJE --> ".$mensaje);
				
				$curl = curl_init();
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 300,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $mensaje,
					CURLOPT_HTTPHEADER => [
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);		
				

				$this->escribe_log("Niubiz_Reporte","RESPONSE --> ".$response);
				
				// ================================
				// 🚀 Paso 4: Procesar respuesta
				// ================================
				$json = json_decode($response, true); //json de respuesta impresora

				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json)), 200); 
			}else{
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json['response'])), 200); 
			}
		} catch (Exception $e) {
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function getNiubizCierre() 
	{  	
		try {
			$this->escribe_log("Niubiz_Cierre_Terminal","********************************* getNiubizCierre **************************************");		

			$conn = $this->conectarDBOracle();
			if (!$conn) {
				throw new Exception("No se pudo conectar a Oracle");
			}

			
			$mensaje = '';

			$url = 'http://tekappyprueba01:8081/pcl/batch';	
			$this->escribe_log("Niubiz_Cierre_Terminal","URL --> ".$url);
			$this->escribe_log("Niubiz_Cierre_Terminal","MENSAJE (NO CONTIENE) --> ".$mensaje);
			
			$curl = curl_init();
			curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 300,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $mensaje,
				CURLOPT_HTTPHEADER => [
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json"
				],
			]);
			
			$response = curl_exec($curl);
			$err = curl_error($curl);
			curl_close($curl);		
			

			$this->escribe_log("Niubiz_Cierre_Terminal","RESPONSE --> ".$response);

			
			// ================================
			// 🚀 Paso 4: Procesar respuesta
			// ================================
			$json = json_decode($response, true); //json de respuesta con el reporte
			

			
			if(isset($json['statusCode'])){
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $json['response'])), 200); 
			}else{

				$jsonResponse = $this->getConfiguracionParamPRISM("IMPRESORA_EXTERNA");
				$config = json_decode($jsonResponse, true)[0];

				$mensaje = '{
					"report": "'.$json['report'].'",
					"printerName": "'.$config['VALOR'].'",
					"storeCode": "",
					"caja": "",
					"cortar": true
				}';

				$url = 'http://tekappyprueba01:8089/TekappyWebApi/api/Impresion';	
				
				$this->escribe_log("Niubiz_Cierre_Terminal","URL --> ".$url);
				$this->escribe_log("Niubiz_Cierre_Terminal","MENSAJE --> ".$mensaje);
				
				$curl = curl_init();
				curl_setopt_array($curl, [
					CURLOPT_URL => $url,
					CURLOPT_RETURNTRANSFER => true,
					CURLOPT_ENCODING => "",
					CURLOPT_MAXREDIRS => 10,
					CURLOPT_TIMEOUT => 300,
					CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
					CURLOPT_SSL_VERIFYPEER => false,
					CURLOPT_CUSTOMREQUEST => "POST",
					CURLOPT_POSTFIELDS => $mensaje,
					CURLOPT_HTTPHEADER => [
						"Content-Type: application/json; charset=UTF-8",
						"Accept: application/json"
					],
				]);
				
				$response = curl_exec($curl);
				$err = curl_error($curl);
				curl_close($curl);		
				

				$this->escribe_log("Niubiz_Cierre_Terminal","RESPONSE --> ".$response);
				
				// ================================
				// 🚀 Paso 4: Procesar respuesta
				// ================================
				$json = json_decode($response, true); //json de respuesta impresora

				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" => $json)), 200); 

				
			}
			
		} catch (Exception $e) {
			$this->escribe_log("Niubiz_trx","EXCEPCION --> ".$e->getMessage());
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}				
	}

	private function insertDevolucionCD(){

		$conn = $this->conectarDBOracle();
		$this->escribe_log("DevolucionCD" , "########################## Entro a insertDevolución CD ###################################");

		// Leer JSON
		$json = file_get_contents('php://input');
		$data = json_decode($json, true, 512, JSON_BIGINT_AS_STRING);

		$store_sid = $data['store_sid'] ?? null;
		$controller_sid = $data['controller_sid'] ?? null;
		$items = $data['items'] ?? [];

		// Validaciones
		if (!$store_sid) {
			http_response_code(400);
			echo json_encode(["error" => "store_sid es requerido"]);
			exit;
		}

		if (!is_array($items) || count($items) === 0) {
			http_response_code(400);
			echo json_encode(["error" => "No se recibieron items válidos"]);
			exit;
		}

		// Obtener SID
		$stmtSid = oci_parse($conn, "SELECT rps.getsid() AS SID FROM dual");
		oci_execute($stmtSid);
		$rowSid = oci_fetch_assoc($stmtSid);
		$voucher_sid = $rowSid['SID'];

		// =========================
		// INSERT VOUCHER
		// =========================
		$sqlVoucher = "
			INSERT INTO rps.voucher (
				sid, created_by, created_datetime, controller_sid, origin_application, post_date,
				row_version, tenant_sid, sbs_sid, store_sid, vou_no, vou_type, vou_class,
				vend_sid, payee_sid, clerk_sid, orig_store_sid, status, proc_status, cost_handling_code,
				update_price_flag, use_vat, audited, cms, verified, approvby_sid, approv_date,
				held, active, controller, orig_controller, createdby_sid, slip_flag, approv_status,
				pending_override, tax_area_sid, custom8, publish_status
			) VALUES (
				$voucher_sid,
				'SYSADMIN',
				SYSTIMESTAMP,
				$controller_sid,
				'RProPrismWeb',
				SYSTIMESTAMP,
				7,
				(SELECT sid FROM rps.TENANT),
				(SELECT sid FROM rps.SUBSIDIARY WHERE sbs_no = 5),
				$store_sid,
				(SELECT NVL(MAX(vou_no),0) + 1 FROM rps.voucher),
				1,
				0,
				(SELECT sid FROM rps.vendor WHERE vend_code = 'CD' AND sbs_sid = (SELECT sid FROM rps.SUBSIDIARY WHERE sbs_no = 5)),
				(SELECT sid FROM rps.vendor WHERE vend_code = 'CD' AND sbs_sid = (SELECT sid FROM rps.SUBSIDIARY WHERE sbs_no = 5)),
				(SELECT sid FROM rps.EMPLOYEE WHERE user_name = 'SYSADMIN'),
				$store_sid,
				3,
				0,
				1,
				0,
				1,
				0,
				0,
				0,
				(SELECT sid FROM rps.EMPLOYEE WHERE user_name = 'SYSADMIN'),
				SYSTIMESTAMP,
				0,
				1,
				66,
				66,
				(SELECT sid FROM rps.EMPLOYEE WHERE user_name = 'SYSADMIN'),
				0,
				2,
				0,
				(SELECT sid FROM rps.TAX_AREA WHERE sbs_sid = (SELECT sid FROM rps.SUBSIDIARY WHERE sbs_no = 5)),
				'CON_DISCREPANCIA',
				2
			)
		";

		$this->escribe_log("DevolucionCD" , "Insert voucher:");
		$this->escribe_log("DevolucionCD" , $sqlVoucher);

		$stmt = oci_parse($conn, $sqlVoucher);
		if (!oci_execute($stmt)) {
			$e = oci_error($stmt);
			$this->mostrarRespuesta($this->convertirJson([
				'estado' => "error",
				"msg" => $e['message']
			]), 200);
			return;
		}

		// =========================
		// HELPERS
		// =========================

		// Valores normales
		$getValue = function($item, $key, $default = "NULL") {
			if (!isset($item[$key]) || $item[$key] === null || $item[$key] === '') return $default;
			if (is_bool($item[$key])) return $item[$key] ? 1 : 0;
			if (is_numeric($item[$key])) return $item[$key];
			return "'" . str_replace("'", "''", $item[$key]) . "'";
		};

		// =========================
		// INSERT ITEMS
		// =========================

		$sql = "INSERT ALL ";

		foreach ($items as $item) {

			$sql .= "INTO RPS.VOU_ITEM (
				SID, CREATED_BY, CREATED_DATETIME, MODIFIED_BY, MODIFIED_DATETIME, CONTROLLER_SID,
				ORIGIN_APPLICATION, POST_DATE, ROW_VERSION, TENANT_SID, VOU_SID, ITEM_POS, ITEM_SID,
				QTY, ORIG_QTY, PRICE, COST, FC_COST, CURRENCY_SID, TAX_CODE_SID, TAX_PERC,
				TAX_AREA2_SID, TAX_CODE2_SID, TAX_PERC2, TAX_AMT_EXCL, TAX_AMT_INCL, SHIPPING_AMT, DISC_AMT,
				CARTON_NO, CARTON_STATUS, CUST_FLD, SCAN_UPC, SERIAL_NO, LOT_NUMBER,
				UDF_VALUE1, UDF_VALUE2, UDF_VALUE3, UDF_VALUE4, ORIG_COST,
				ITEM_NOTE1, ITEM_NOTE2, ITEM_NOTE3, ITEM_NOTE4, ITEM_NOTE5,
				ITEM_NOTE6, ITEM_NOTE7, ITEM_NOTE8, ITEM_NOTE9, ITEM_NOTE10,
				SPREAD_FEE_AMT, ALT_UPC, ALT_ALU, ALT_COST, ALT_VEND_CODE,
				ARCHIVED, FROM_ASN, SN_QTY, SN_ACTIVE, SN_RECEIVED,
				SN_SOLD, SN_TRANSFERRED, SN_SO_RESERVED, SN_RETURNED, SN_RETURNED_TO_VND,
				SN_ADJUSTED, INVN_SBS_VENDOR_SID, SUBLOC_ID, FLAG
			) VALUES (
				rps.getsid(),
				{$getValue($item,'CREATED_BY','\'SYSADMIN\'')},
				SYSTIMESTAMP,
				{$getValue($item,'MODIFIED_BY','\'SYSADMIN\'')},
				SYSTIMESTAMP,
				{$getValue($item,'CONTROLLER_SID')},
				{$getValue($item,'ORIGIN_APPLICATION','\'RProPrismWeb\'')},
				SYSTIMESTAMP,
				{$getValue($item,'ROW_VERSION',1)},
				{$getValue($item,'TENANT_SID')},
				$voucher_sid,
				{$getValue($item,'ITEM_POS')},
				{$getValue($item,'ITEM_SID')},
				{$getValue($item,'QTY',0)},
				{$getValue($item,'ORIG_QTY',0)},
				{$getValue($item,'PRICE',0)},
				{$getValue($item,'COST',0)},
				{$getValue($item,'FC_COST',0)},
				{$getValue($item,'CURRENCY_SID')},
				{$getValue($item,'TAX_CODE_SID')},
				{$getValue($item,'TAX_PERC',0)},
				{$getValue($item,'TAX_AREA2_SID')},
				{$getValue($item,'TAX_CODE2_SID')},
				{$getValue($item,'TAX_PERC2')},
				{$getValue($item,'TAX_AMT_EXCL')},
				{$getValue($item,'TAX_AMT_INCL')},
				{$getValue($item,'SHIPPING_AMT')},
				{$getValue($item,'DISC_AMT')},
				{$getValue($item,'CARTON_NO')},
				{$getValue($item,'CARTON_STATUS')},
				{$getValue($item,'CUST_FLD')},
				{$getValue($item,'UPC')},
				{$getValue($item,'SERIAL_NO')},
				{$getValue($item,'LOT_NUMBER')},
				{$getValue($item,'UDF_VALUE1')},
				{$getValue($item,'UDF_VALUE2')},
				{$getValue($item,'UDF_VALUE3')},
				{$getValue($item,'UDF_VALUE4')},
				{$getValue($item,'ORIG_COST')},
				{$getValue($item,'ITEM_NOTE1')},
				{$getValue($item,'ITEM_NOTE2')},
				{$getValue($item,'ITEM_NOTE3')},
				{$getValue($item,'ITEM_NOTE4')},
				{$getValue($item,'ITEM_NOTE5')},
				{$getValue($item,'ITEM_NOTE6')},
				{$getValue($item,'ITEM_NOTE7')},
				{$getValue($item,'ITEM_NOTE8')},
				{$getValue($item,'ITEM_NOTE9')},
				{$getValue($item,'ITEM_NOTE10')},
				{$getValue($item,'SPREAD_FEE_AMT')},
				{$getValue($item,'ALT_UPC')},
				{$getValue($item,'ALT_ALU')},
				{$getValue($item,'ALT_COST')},
				{$getValue($item,'ALT_VEND_CODE')},
				{$getValue($item,'ARCHIVED',1)},
				{$getValue($item,'FROM_ASN',0)},
				{$getValue($item,'SN_QTY')},
				{$getValue($item,'SN_ACTIVE')},
				{$getValue($item,'SN_RECEIVED')},
				{$getValue($item,'SN_SOLD')},
				{$getValue($item,'SN_TRANSFERRED')},
				{$getValue($item,'SN_SO_RESERVED')},
				{$getValue($item,'SN_RETURNED')},
				{$getValue($item,'SN_RETURNED_TO_VND')},
				{$getValue($item,'SN_ADJUSTED')},
				{$getValue($item,'INVN_SBS_VENDOR_SID')},
				{$getValue($item,'SUBLOC_ID',-1)},
				{$getValue($item,'FLAG',0)}
			) ";
		}

		$sql .= "SELECT * FROM dual";

		$this->escribe_log("DevolucionCD" , $sql);

		$stmt = oci_parse($conn, $sql);
		if (!oci_execute($stmt)) {
			$e = oci_error($stmt);
			$this->mostrarRespuesta($this->convertirJson([
				'estado' => "error",
				"msg" => $e['message']
			]), 200);
		} else {
			$this->mostrarRespuesta($this->convertirJson([
				'estado' => "success",
				'sid' => $voucher_sid,
				"msg" => "Registro insertado correctamente"
			]), 200);
		}
	}

	private function getDatosTenderRef(){
		try {
			$jsonResponse = $this->getConfiguracionParamPRISM("HOSTNAME_HQ");
			$config = json_decode($jsonResponse, true)[0];
			$conn = $this->conectarDBOracleCms($config['VALOR']);

			$sid = $_REQUEST['sid'];

			$sql = "
				SELECT 
					t.amount AS AMOUNT,
					c.eftdata12 AS EFTDATA12,
                    c.eftdata1 AS EFTDATA1,
                    t.sid AS TENDER_SID
				FROM 
					rps.tender t
				INNER JOIN 
					rps.tender_credit_card c 
					ON t.sid = c.tender_sid
				WHERE 
					t.doc_sid = :sid
			";

			$stid = oci_parse($conn, $sql);
			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);
			if (!$r) {
				$e = oci_error($stid);
				
				return "";
			}

			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
			if($nrows  > 0)
			{
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			
			} else {
				return "";
			}
		} catch (Exception $e) {
			var_dump("Excepción:", $e->getMessage());
			return "";
		}			
	}

	private function updateDocFacturandoJS(){
		$conn = $this->conectarDBOracle();
		$sid  = $_REQUEST['sid'];

		$sql = "
			UPDATE REPORTUSER.TKPY_PROCESO_FACTURACION
			SET FECHA_TERMINO = SYSDATE
			WHERE doc_sid = :sid
		";

		$stid = oci_parse($conn, $sql);
		oci_bind_by_name($stid, ":sid", $sid);

		$r = oci_execute($stid, OCI_NO_AUTO_COMMIT);

		if (!$r) {
			$e = oci_error($stid);
			$this->mostrarRespuesta(
				$this->convertirJson([
					'estado' => "error",
					'msg'    => $e['message']
				]),
				200
			);
			return;
		}

		$rows = oci_num_rows($stid);

		// Si no encontró filas, igual es OK
		oci_commit($conn);

		$this->escribe_log(
			"IntegracionFacturacion",
			"Update facturación sid {$sid}, filas afectadas: {$rows}"
		);

		$this->mostrarRespuesta(
			$this->convertirJson([
				'estado' => "ok",
				'msg'    => $rows > 0
					? "Registro actualizado"
					: "No existe registro para el sid, sin cambios"
			]),
			200
		);
	}


	private function getDocFacturando(){
		try {
			$conn = $this->conectarDBOracle();
			$this->escribe_log("IntegracionFacturacion", "***************************************************");

			$sid = $_REQUEST['sid'];
			$this->escribe_log("IntegracionFacturacion", "VALIDANDO TABLA : TKPY_PROCESO_FACTURACION para SID: ".$sid);

			$sql = "
				SELECT 
					DOC_SID
				FROM 
					REPORTUSER.TKPY_PROCESO_FACTURACION 
				WHERE 
					doc_sid = :sid
			";

			$stid = oci_parse($conn, $sql);
			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);
			if (!$r) {
				$this->escribe_log("IntegracionFacturacion", "No se pudo ejecutar el proceso de validación de reproceso");
				return $this->mostrarRespuesta(
					$this->convertirJson(array('status' => "error", "msg" => "No se pudo ejecutar el proceso de validación de reproceso")),
					200
				);		
			}

			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);

			// 2. Si encontró registros → error
			if ($nrows > 0) {
				$sql = "
					SELECT 
						*
					FROM 
						RPS.DOCUMENT 
					WHERE 
						doc_sid = :sid AND TRACKING_NO IS NOT NULL
				";

				$stid = oci_parse($conn, $sql);
				oci_bind_by_name($stid, ":sid", $sid);

				$r = oci_execute($stid);
				if (!$r) {
					$this->escribe_log("IntegracionFacturacion", "Entrando a validacion de segundos");
					// Obtener la fecha de inicio del proceso
					$sqlFecha = "
						SELECT ROUND((SYSDATE - CAST(FECHA_INICIO AS DATE)) * 86400) AS DIF_SEGUNDOS , FECHA_INICIO 
						FROM REPORTUSER.TKPY_PROCESO_FACTURACION
						WHERE DOC_SID = :sid
					";

					$stidFecha = oci_parse($conn, $sqlFecha);
					oci_bind_by_name($stidFecha, ":sid", $sid);
					oci_execute($stidFecha);

					$rowFecha = oci_fetch_assoc($stidFecha);
					$this->escribe_log("IntegracionFacturacion", "Fecha : ".$rowFecha['FECHA_INICIO']);
					$this->escribe_log("IntegracionFacturacion", "Diferencia segundos : ".$rowFecha['DIF_SEGUNDOS']);
					

					if ($rowFecha) {
                        $segundos =  $rowFecha['DIF_SEGUNDOS'];

						if ($segundos >= 40) {

							// Borrar el registro por timeout
							$sqlDel = "
								DELETE FROM REPORTUSER.TKPY_PROCESO_FACTURACION
								WHERE DOC_SID = :sid
							";

							$stidDel = oci_parse($conn, $sqlDel);
							oci_bind_by_name($stidDel, ":sid", $sid);
							oci_execute($stidDel, OCI_NO_AUTO_COMMIT);

							$this->escribe_log("IntegracionFacturacion", "Proceso eliminado por timeout de 40 segundos para SID $sid");
							return $this->mostrarRespuesta(
								$this->convertirJson(array('status' => "ok", "msg" => "pasaron 40 segundos, volviendo a facturar")), 200
							);	
						}else{
							$this->escribe_log("IntegracionFacturacion", "Este documento se encuentra en proceso de facturación, por favor espere unos segundos , si el error persiste por favor contactar a soporte");
							return $this->mostrarRespuesta(
								$this->convertirJson(array('status' => "error", "msg" => "Este documento se encuentra en proceso de facturación, por favor espere unos segundos , si el error persiste por favor contactar a soporte")), 200
							);
						}
					}else{
						$this->escribe_log("IntegracionFacturacion", "No se pudo ejecutar el proceso de validación de reproceso");
						return $this->mostrarRespuesta(
							$this->convertirJson(array('status' => "error", "msg" => "No se pudo ejecutar el proceso de validación de reproceso")),
							200
						);
					}
				}

				$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);
				if($nrows > 0){
					$this->escribe_log("IntegracionFacturacion", "Se encontraron campos de facturación");
					return $this->mostrarRespuesta(
						$this->convertirJson(array('status' => "ok", "msg" => "ok")), 200
					);

					
				}else{
					$this->escribe_log("IntegracionFacturacion", "Este documento se encuentra en proceso de facturación, por favor espere unos segundos , si el error persiste por favor contactar a soporte");
					return $this->mostrarRespuesta(
						$this->convertirJson(array('status' => "error", "msg" => "Este documento se encuentra en proceso de facturación, por favor espere unos segundos , si el error persiste por favor contactar a soporte")), 200
					);
				}
					
			}

			// 3. Si NO encontró registros → insertar
			$insertSql = "
				INSERT INTO REPORTUSER.TKPY_PROCESO_FACTURACION (DOC_SID, FECHA_INICIO, WORKSTATION_NO)
    			VALUES (:sid, SYSDATE, (SELECT workstation_no FROM rps.document WHERE sid = :sid))
			";

			$insertStid = oci_parse($conn, $insertSql);
			oci_bind_by_name($insertStid, ":sid", $sid);

			$insertResult = oci_execute($insertStid, OCI_NO_AUTO_COMMIT);

			if (!$insertResult) {
				oci_rollback($conn);
				$this->escribe_log("IntegracionFacturacion", "No se pudo guardar el documento");
				return $this->mostrarRespuesta(
					$this->convertirJson(array('status' => "error", "msg" => "No se pudo guardar el documento")),
					200
				);
			}

			oci_commit($conn);
			$this->escribe_log("IntegracionFacturacion", "sid guardado");
			// 4. Retornar OK
			return $this->mostrarRespuesta(
				$this->convertirJson(array('status' => "ok", "msg" => "sid guardado")), 200
			);
		} catch (Exception $e) {
			var_dump("Excepción:", $e->getMessage());
			return "";
		}			
	}

	private function getSidPendiente() {  	
		try {
			$conn = $this->conectarDBOracle();
			$sid = $_REQUEST['sid'];

			$this->escribe_log("IntegracionPendientes", "Inicio checkeo venta pendiente sid : ".$sid);

			$sql = "
				SELECT 
					DOC_SID,
					WORKSTATION_NO,
					CASE 
						WHEN WORKSTATION_NO = (SELECT workstation_no FROM rps.document WHERE sid = :sid)
							THEN 'MISMO_WS'
						ELSE 'OTRO_WS'
					END AS TIPO
				FROM REPORTUSER.TKPY_PROCESO_FACTURACION
				WHERE FECHA_TERMINO IS NULL
			";

			$stid = oci_parse($conn, $sql);
			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);
			if (!$r) {
				$this->escribe_log("IntegracionPendientes", "Error al ejecutar");

				return $this->mostrarRespuesta(
					$this->convertirJson(['status' => "error", "msg" => "Error al ejecutar"]), 
					200
				);
			}

			$res = [];
			oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);

			$this->escribe_log("IntegracionPendientes", "Envio respuesta");
			return $this->mostrarRespuesta(
				$this->convertirJson($res), 
				200
			);

		} catch (Exception $e) {
			return $this->mostrarRespuesta(
				$this->convertirJson(['status' => "error", "msg" => "error"]), 
				200
			);
		}
	}

	private function getSidPendienteXworkstation() {  	
		try {
			$conn = $this->conectarDBOracle();
			$ws_no = $_REQUEST['ws_no'];

			$this->escribe_log("IntegracionPendientes", "Inicio checkeo venta pendiente en cierre. wokstation_no : ".$ws_no);
			$sql = "
				SELECT 
					DOC_SID,
					WORKSTATION_NO,
					CASE 
						WHEN WORKSTATION_NO = :ws_no
							THEN 'MISMO_WS'
						ELSE 'OTRO_WS'
					END AS TIPO
				FROM REPORTUSER.TKPY_PROCESO_FACTURACION
				WHERE FECHA_TERMINO IS NULL
			";

			$stid = oci_parse($conn, $sql);
			oci_bind_by_name($stid, ":ws_no", $ws_no);

			$r = oci_execute($stid);
			if (!$r) {
				$this->escribe_log("IntegracionPendientes", "Error al ejecutar");
				return $this->mostrarRespuesta(
					$this->convertirJson(['status' => "error", "msg" => "Error al ejecutar"]), 
					200
				);
			}

			$res = [];
			oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);

			return $this->mostrarRespuesta(
				$this->convertirJson($res), 
				200
			);

		} catch (Exception $e) {
			$this->escribe_log("IntegracionPendientes", "Error error");
			return $this->mostrarRespuesta(
				$this->convertirJson(['status' => "error", "msg" => "error"]), 
				200
			);
		}
	}

	private function updateDocument() {  	
		try {
			$conn = $this->conectarDBOracle();
			$sid = $_REQUEST['sid'];
			$folio = $_REQUEST['folio'];
			$ted = $_REQUEST['ted'];

			$this->escribe_log("IntegracionFacturacion", "Actualizando document del sid : ".$sid);
			$sql = "UPDATE RPS.DOCUMENT SET TRACKING_NO = :folio, FISCAL_DOC_NO = :folio, DOC_NO = :folio , UDF_CLOB = :ted 
				WHERE 
					sid = :sid
			";

			$this->escribe_log("IntegracionFacturacion", "Ejecutando update : ".$sql);
			$this->escribe_log("IntegracionFacturacion", "sid : ".$sid);
			$this->escribe_log("IntegracionFacturacion", "folio : ".$folio);
			$this->escribe_log("IntegracionFacturacion", "ted : ".$ted);


			$stid = oci_parse($conn, $sql);
			oci_bind_by_name($stid, ":sid", $sid);
			oci_bind_by_name($stid, ":folio", $folio);
			oci_bind_by_name($stid, ":ted", $ted);

			$r = oci_execute($stid);

			if (!$r) {
				$e = oci_error($stid);  // Para errores de oci_execute, pase el gestor de sentencia
				$this->escribe_log("IntegracionFacturacion", "Error en update : ".$e['message']);
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "error", "msg" => $e['message'])), 200); 
					
			}else{
				$this->escribe_log("IntegracionFacturacion", "Registro actualizado correctamente");
				$this->mostrarRespuesta($this->convertirJson(array('estado' => "ok", "msg" =>"Registro actualizado" )), 200); 
			}

		} catch (Exception $e) {
			return $this->mostrarRespuesta(
				$this->convertirJson(['status' => "error", "msg" => "error"]), 
				200
			);
		}
	}

	private function getPrintVoucherNiubiz(){
		try {
			$this->escribe_log("Niubiz_trx","********************************* getPrintVoucherNiubiz **************************************");

			// Soporta JSON body (application/json) y también params/form-data
			$rawInput = file_get_contents('php://input');
			$input = json_decode($rawInput, true);
			if (!is_array($input)) { $input = []; }

			$voucherClient   = $input['voucherClient']   ?? ($_REQUEST['voucherClient']   ?? '');
			$voucherMerchant = $input['voucherMerchant'] ?? ($_REQUEST['voucherMerchant'] ?? '');
			$printClient     = $input['printClient']     ?? ($_REQUEST['printClient']     ?? 'S');
			$printMerchant   = $input['printMerchant']   ?? ($_REQUEST['printMerchant']   ?? 'S');

			$this->escribe_log("Niubiz_trx","RAW_INPUT --> ".$rawInput);
			$this->escribe_log("Niubiz_trx","PARAMS voucherClient len=".strlen((string)$voucherClient)." voucherMerchant len=".strlen((string)$voucherMerchant));
			$this->escribe_log("Niubiz_trx","PARAMS printClient=".$printClient." printMerchant=".$printMerchant);

			if ($voucherClient === '' && $voucherMerchant === '') {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'Parámetros faltantes: voucherClient/voucherMerchant'
				]), 200);
				return;
			}

			// Mantengo tu patrón de validar conexión
			$conn = $this->conectarDBOracle();
			if (!$conn) {
				throw new Exception("No se pudo conectar a Oracle");
			}

			// Obtener impresora configurada
			$jsonResponse = $this->getConfiguracionParamPRISM("IMPRESORA_EXTERNA");
			$this->escribe_log("Niubiz_trx","CONFIG IMPRESORA_EXTERNA --> ".$jsonResponse);

			$configArr = json_decode($jsonResponse, true);

			// Soportar 2 formatos comunes:
			// 1) [ { "VALOR": "..." } ]
			// 2) { "data": [ { "VALOR": "..." } ] }  (o "DATA")
			$printerName = '';

			if (is_array($configArr)) {
				if (isset($configArr[0]['VALOR'])) {
					$printerName = (string)$configArr[0]['VALOR'];
				} elseif (isset($configArr['data'][0]['VALOR'])) {
					$printerName = (string)$configArr['data'][0]['VALOR'];
				} elseif (isset($configArr['DATA'][0]['VALOR'])) {
					$printerName = (string)$configArr['DATA'][0]['VALOR'];
				}
			}

			$printerName = trim($printerName);

			if ($printerName === '') {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'No hay impresora configurada en IMPRESORA_EXTERNA'
				]), 200);
				return;
			}

			// Armar "report" a imprimir
			$reportParts = [];

			if ($printMerchant === "S" && $voucherMerchant !== '') {
				$reportParts[] = $voucherMerchant;
			}
			if ($printClient === "S" && $voucherClient !== '') {
				$reportParts[] = $voucherClient;
			}

			if (count($reportParts) === 0) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'Nada que imprimir: printClient/printMerchant desactivados o vouchers vacíos'
				]), 200);
				return;
			}

			// Normaliza saltos de línea
			$report = implode("\n\n", $reportParts);
			$report = str_replace(["\r\n", "\r"], "\n", $report);

			$payload = [
				"report"      => $report,
				"printerName" => $printerName,
				"storeCode"   => "",
				"caja"        => "",
				"cortar"      => true
			];

			$mensaje = json_encode($payload, JSON_UNESCAPED_UNICODE);

			$url = 'http://tekappyprueba01:8089/TekappyWebApi/api/Impresion';
			$this->escribe_log("Niubiz_trx","URL --> ".$url);
			$this->escribe_log("Niubiz_trx","MENSAJE --> ".$mensaje);

			$curl = curl_init();
			curl_setopt_array($curl, [
				CURLOPT_URL => $url,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_ENCODING => "",
				CURLOPT_MAXREDIRS => 10,
				CURLOPT_TIMEOUT => 300,
				CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
				CURLOPT_SSL_VERIFYPEER => false,
				CURLOPT_CUSTOMREQUEST => "POST",
				CURLOPT_POSTFIELDS => $mensaje,
				CURLOPT_HTTPHEADER => [
					"Content-Type: application/json; charset=UTF-8",
					"Accept: application/json"
				],
			]);
			$response1 = curl_exec($curl); // 1ra impresión [web:17]
			$err1 = curl_error($curl);
			$httpCode1 = curl_getinfo($curl, CURLINFO_HTTP_CODE);
			$response2 = curl_exec($curl); // 2da impresión [web:17]
			$err2 = curl_error($curl);
			$httpCode2 = curl_getinfo($curl, CURLINFO_HTTP_CODE);
			curl_close($curl);
			

			$this->escribe_log("Niubiz_trx","HTTP_CODE --> ".$httpCode);
			$this->escribe_log("Niubiz_trx","RESPONSE --> ".$response);



			if (!empty($err)) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'Error impresión (cURL): '.$err
				]), 200);
				return;
			}

			if ($response === false || $response === '') {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => 'Respuesta vacía desde servicio de impresión'
				]), 200);
				return;
			}

			$json = json_decode($response, true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				// Si el servicio devuelve texto plano o HTML
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => ($httpCode >= 400 ? 'error' : 'ok'),
					'msg' => [
						'raw' => $response,
						'httpCode' => $httpCode,
						'warning' => 'Respuesta no JSON'
					]
				]), 200);
				return;
			}

			// Si el servicio usa statusCode interno
			if (isset($json['statusCode']) && (int)$json['statusCode'] >= 400) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => $json
				]), 200);
				return;
			}

			if ($httpCode >= 400) {
				$this->mostrarRespuesta($this->convertirJson([
					'estado' => 'error',
					'msg' => $json
				]), 200);
				return;
			}

			$this->mostrarRespuesta($this->convertirJson([
				'estado' => 'ok',
				'msg' => $json
			]), 200);

		} catch (Exception $e) {
			$this->escribe_log("Niubiz_trx","EXCEPCION --> ".$e->getMessage());
			$this->mostrarRespuesta($this->convertirJson($this->devolverError(2)), 200);
		}
	}

	private function getEscribeLog() {
		try {

			$raw = file_get_contents('php://input');
			$data = json_decode($raw, true);

			$nombre  = $data['nombre'] ?? 'default_log';
			$mensaje = $data['mensaje'] ?? '';
			$sid     = $data['sid'] ?? '';

			$this->escribe_log($nombre, "Voucher Sid : " . $sid);

			// si mensaje ya es JSON, escríbelo tal cual
			if (is_array($mensaje)) {
				$this->escribe_log($nombre, json_encode($mensaje, JSON_PRETTY_PRINT));
			} else {
				$this->escribe_log($nombre, $mensaje);
			}

			$this->mostrarRespuesta(
				$this->convertirJson(['estado' => 'ok', 'msg' => 'ok']),
				200
			);

		} catch (Exception $e) {
			$this->escribe_log("Niubiz_trx", "EXCEPCION --> " . $e->getMessage());
			$this->mostrarRespuesta(
				$this->convertirJson($this->devolverError(2)),
				200
			);
		}
	}

	private function getLogActualizaVersionWebClient()	{
		try {
			$accion = $_REQUEST['accion'] ?? 'UNDEFINED';
			$local  = $_REQUEST['local']  ?? 'UNKNOWN';
			$remote = $_REQUEST['remote'] ?? 'UNKNOWN';
			$ip     = $_SERVER['REMOTE_ADDR'] ?? 'NO_IP';

			$mensaje = "ip=$ip accion=$accion local=$local remote=$remote";
			
			$this->escribe_log('webclient_version', $mensaje);

			$this->mostrarRespuesta(
				$this->convertirJson(['status' => 'ok']),
				200
			);

		} catch (Exception $e) {

			$this->escribe_log(
				'webclient_version_error',
				'ERROR ' . $e->getMessage()
			);

			$this->mostrarRespuesta(
				$this->convertirJson(['status' => 'error']),
				500
			);
		}
	} 

	private function getVoucherItems(){
		try {
			$this->escribe_log("ConsultaVoucher", "entre");
			$conn = $this->conectarDBOracle();
			$this->escribe_log("ConsultaVoucher", "antes de capturar el sid");
			$sid = $_REQUEST['sid'];
			$this->escribe_log("ConsultaVoucher", "despues. Sid : ".$sid);

			$sql = "SELECT vi.*, isi.ALU  FROM RPS.VOU_ITEM vi
				INNER JOIN rps.INVN_SBS_ITEM isi ON vi.item_sid = isi.sid
				WHERE VOU_SID = $sid";
			$this->escribe_log("ConsultaVoucher", "sql : ".$sql);
			$stid = oci_parse($conn, $sql);

			oci_bind_by_name($stid, ":sid", $sid);

			$r = oci_execute($stid);
			if (!$r) {
				$this->escribe_log("ConsultaVoucher", "error 1");
				$e = oci_error($stid);
				return "ERROR: " . $e['message'];
			}

			$nrows = oci_fetch_all($stid, $res, null, null, OCI_FETCHSTATEMENT_BY_ROW);

			if($nrows > 0){
				$this->escribe_log("ConsultaVoucher", "retornando");
				$this->mostrarRespuesta($this->convertirJson($res), 200); 
			} else {
				$this->mostrarRespuesta($this->convertirJson($this->devolverError(3)), 200); 	
				return "";        
			}

		} catch (Exception $e) {
			$this->escribe_log("ConsultaVoucher", "me cai");
			return "ERROR " . $e->getMessage();
		}        
	}




    // IZIPAY API REST v2.3. Helpers are excluded from the legacy URL dispatcher.
    private function izipayConfig() {
        $config = array(
            'base_url' => getenv('IZIPAY_BASE_URL') ?: 'http://127.0.0.1:9090/API_PPAD',
            'usuario' => getenv('IZIPAY_USUARIO') ?: 'izipay',
            'password' => getenv('IZIPAY_PASSWORD') ?: 'izipay',
            'moneda' => getenv('IZIPAY_MONEDA') ?: '604',
            // This terminal requires BIN capture before the final purchase.
            // Set IZIPAY_CAPTURE_BIN=0 only for terminals configured without that flow.
            'capture_bin' => getenv('IZIPAY_CAPTURE_BIN') !== '0',
			//'ecr_transaccion' => '67',
			//'ecr_data_adicional' => '0',
            'state_dir' => getenv('IZIPAY_STATE_DIR') ?: sys_get_temp_dir().'/prism-izipay',
            'timeout' => 180
        );
        // Optional PHP config outside the public directory. Terminal selection is server-side.
        $file = getenv('IZIPAY_CONFIG_FILE');
        $this->izipayLog('config_origen', array('IZIPAY_CONFIG_FILE'=>$file ?: null,
            'archivo_existe'=>$file ? is_file($file) : false,
            'variables_entorno'=>array('IZIPAY_BASE_URL'=>getenv('IZIPAY_BASE_URL') !== false,
                'IZIPAY_USUARIO'=>getenv('IZIPAY_USUARIO') !== false, 'IZIPAY_PASSWORD'=>getenv('IZIPAY_PASSWORD') !== false,
                'IZIPAY_MONEDA'=>getenv('IZIPAY_MONEDA') !== false, 'IZIPAY_CAPTURE_BIN'=>getenv('IZIPAY_CAPTURE_BIN'),
                'IZIPAY_STATE_DIR'=>getenv('IZIPAY_STATE_DIR') !== false, 'IZIPAY_LOG_DIR'=>getenv('IZIPAY_LOG_DIR') !== false)));
        if ($file && is_file($file)) {
            $settings = require $file;
            if (!is_array($settings)) { $this->izipayLog('config_error', array('motivo'=>'el archivo de configuracion no devuelve un arreglo')); throw new Exception('Configuración IZIPAY inválida.'); }
            $config = array_merge($config, $settings);
            $this->izipayLog('config_archivo', array('claves'=>array_keys($settings)));
        }
        if (isset($config['terminales'])) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            $this->izipayLog('config_terminal', array('ip_caja'=>$ip, 'terminales_configuradas'=>array_keys((array)$config['terminales']),
                'encontrada'=>isset($config['terminales'][$ip])));
            if (!isset($config['terminales'][$ip])) throw new Exception('Caja sin terminal IZIPAY configurado.');
            $config = array_merge($config, $config['terminales'][$ip]);
        }
        $this->izipayLog('config', array('base_url'=>$config['base_url'], 'usuario_configurado'=>$config['usuario'] !== '',
            'password_configurado'=>$config['password'] !== '', 'moneda'=>$config['moneda'],
            'capture_bin'=>!empty($config['capture_bin']), 'state_dir'=>$config['state_dir'], 'timeout'=>$config['timeout']));
        if (!preg_match('~^https?://[^\s?#]+/API_PPAD/?$~', $config['base_url']) ||
            $config['usuario'] === '' || $config['password'] === '') {
            $this->izipayLog('config_error', array('motivo'=>'URL debe terminar en /API_PPAD y usuario/clave no pueden ir vacios',
                'base_url'=>$config['base_url']));
            throw new Exception('Configure URL, usuario y contraseña de IZIPAY en el servidor.');
        }
        return $config;
    }

    private function izipayInput() {
        $body = file_get_contents('php://input');
        $json = $body !== '' ? json_decode($body, true) : array();
        $this->izipayLog('input', array('content_type'=>$_SERVER['CONTENT_TYPE'] ?? null, 'body_bytes'=>strlen((string)$body),
            'body_json_valido'=>$body === '' ? null : is_array($json),
            'json_error'=>($body !== '' && !is_array($json)) ? json_last_error_msg() : null,
            'campos_post'=>array_keys($_POST), 'campos_get'=>array_keys($_GET)));
        return array_merge($_POST, $_GET, is_array($json) ? $json : array());
    }

    private function izipayAmount($value) {
        $value = (string)$value;
        if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', $value, $m)) {
            throw new Exception('Monto inválido: use un valor positivo con hasta dos decimales.');
        }
        $minor = ltrim($m[1].str_pad($m[2] ?? '', 2, '0'), '0');
        if ($minor === '' || strlen($minor) > 12) throw new Exception('Monto fuera de rango.');
        $this->izipayLog('monto', array('recibido'=>$value, 'enviado_ecr_amount'=>str_pad($minor, 3, '0', STR_PAD_LEFT)));
        return str_pad($minor, 3, '0', STR_PAD_LEFT);
    }

    private function izipayHttp($config, $resource, $body, $token = '') {
        $started = microtime(true);
        $this->izipayLog('request', array('resource'=>$resource, 'data'=>$this->izipayLogData((array)$body)));
        $headers = array('Content-Type: application/json', 'Accept: application/json');
        if ($token !== '') $headers[] = 'Authorization: Bearer '.$token;
        $this->izipayLog('request_detalle', array('resource'=>$resource, 'url'=>rtrim($config['base_url'], '/').'/'.$resource,
            'metodo'=>'POST', 'con_token'=>$token !== '', 'connect_timeout_s'=>10, 'timeout_s'=>(int)$config['timeout'],
            'curl_disponible'=>function_exists('curl_init')));
        $curl = curl_init(rtrim($config['base_url'], '/').'/'.$resource);
        curl_setopt_array($curl, array(
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => (int)$config['timeout'],
            CURLOPT_FOLLOWLOCATION => false
        ));
        $raw = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlCode = curl_errno($curl);
        $curlError = curl_error($curl);
        $curlInfo = curl_getinfo($curl);
        curl_close($curl);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $this->izipayLog('response_detalle', array('resource'=>$resource, 'curl_error'=>$curlError !== '' ? $curlError : null,
            'tiempo_conexion_ms'=>isset($curlInfo['connect_time']) ? (int)round($curlInfo['connect_time']*1000) : null,
            'tiempo_total_ms'=>isset($curlInfo['total_time']) ? (int)round($curlInfo['total_time']*1000) : null,
            'ip_destino'=>$curlInfo['primary_ip'] ?? null, 'content_type'=>$curlInfo['content_type'] ?? null,
            'json_error'=>(is_string($raw) && !is_array($data)) ? json_last_error_msg() : null,
            // Solo si la respuesta NO es JSON valido se registra el texto (saneado) para diagnostico.
            'respuesta_no_json'=>(is_string($raw) && !is_array($data)) ? $this->izipaySafeText($raw, 1500) : null,
            'campos_respuesta'=>is_array($data) ? array_keys($data) : null));
        $this->izipayLog('response', array('resource'=>$resource, 'http_status'=>$status,
            'curl_errno'=>$curlCode, 'elapsed_ms'=>(int)round((microtime(true)-$started)*1000),
            'valid_json'=>is_array($data), 'bytes'=>is_string($raw) ? strlen($raw) : 0,
            'data'=>is_array($data) ? $this->izipayLogData($data) : null));
        if ($raw === false || $status < 200 || $status >= 300 || !is_array($data)) {
            $this->izipayLog('response_invalida', array('resource'=>$resource,
                'motivo'=>$raw === false ? 'sin respuesta (cURL '.$curlCode.': '.$curlError.')'
                    : (($status < 200 || $status >= 300) ? 'HTTP '.$status : 'respuesta no es JSON')));
            throw new Exception('No se recibió una respuesta válida de IZIPAY.');
        }
        return $data;
    }

    // LOG COMPLETO (TEKAPPY): texto libre saneado para el log (sin numeros de tarjeta ni tokens largos).
    private function izipaySafeText($text, $max = 2000) {
        if (!is_scalar($text)) return null;
        $text = (string)$text;
        $text = preg_replace('/[0-9]{12,19}/', '[NUMERO OCULTO]', $text);
        $text = preg_replace('/[A-Za-z0-9_+\/.=-]{40,}/', '[DATO OCULTO]', $text);
        $text = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', '.', $text);
        return strlen($text) > $max ? substr($text, 0, $max).'...[cortado '.strlen($text).' bytes]' : $text;
    }

    // LOG COMPLETO (TEKAPPY): resumen de los datos de entrada sin datos sensibles.
    private function izipayInputSummary($input) {
        $keys = is_array($input) ? array_keys($input) : array();
        $summary = array('campos_recibidos'=>$keys);
        foreach (array('monto','moneda','vouNo','lote','request_id','imagen_id','ecr_type_doc_r','ecr_period_pago_r',
            'ecr_product_code_r','ecr_service_code_r','ecr_campos_adic_r') as $k) {
            if (isset($input[$k]) && is_scalar($input[$k])) $summary[$k] = $this->izipaySafeText($input[$k], 100);
        }
        if (isset($input['print_data']) && is_string($input['print_data'])) $summary['print_data_bytes'] = strlen($input['print_data']);
        return $summary;
    }

    private function izipayLogData($data) {
        // Explicit allowlist: exclude login credentials, JWT, PAN, PIN/EMV, signature,
        // customer identity and unrecognised gateway fields. Do not log raw vouchers.
        $allowed = array('ecr_aplicacion','ecr_transaccion','ecr_amount','ecr_currency_code',
            'ecr_data_adicional','ecr_data_adicional2','ecr_data_adicional3',
            'resultado','response_code','approval_code','amount','currency_code',
            'card_id','read_type','batch_number','trace_number','trace_unique','terminal_number','imagen_id');
        $safe = array();
        foreach ($allowed as $key) if (isset($data[$key]) && is_scalar($data[$key])) $safe[$key] = $data[$key];
        if (isset($data['message']) && is_string($data['message'])) {
            $message = preg_replace('/[0-9]{12,19}/', '[NUMERO OCULTO]', $data['message']);
            $message = preg_replace('/[A-Za-z0-9_+\/.=-]{40,}/', '[DATO OCULTO]', $message);
            $safe['message'] = substr($message, 0, 1000);
        }
        if (isset($data['print_data']) && is_string($data['print_data'])) {
            $safe['voucher_bytes'] = strlen($data['print_data']);
            preg_match_all('/[\x00-\x1f]/', $data['print_data'], $matches);
            $safe['voucher_controls'] = array_values(array_unique(array_map('bin2hex', $matches[0])));
        }
        return $safe;
    }

    private function izipayLog($event, $details = array()) {
        $dir = getenv('IZIPAY_LOG_DIR') ?: $this->_izipayLogDir;
        // Daily JSONL files outside the public WebClient, using the caja's PHP clock.
        $entry = array('time'=>date('c'), 'trace_id'=>$this->_izipayTrace,
            'operation'=>$this->_izipayOperation, 'event'=>$event, 'details'=>$details);
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ((!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) ||
            @file_put_contents($dir.'/izipay-'.date('Y-m-d').'.log', $line.PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            $this->_izipayLogFailed = true; // Never turn an approved charge into a failed payment.
        }
    }

    private function izipayPayload($operation, $input, $config) {
        $codes = array('Payment'=>'01', 'PaymentDCC'=>'01', 'CancelPayment'=>'06',
            'Reimpresion'=>'11', 'ReporteDetallado'=>'09', 'ReporteTotales'=>'10',
            'ReporteDetalladoCierre'=>'19', 'ReporteTotalesCierre'=>'20', 'Cierre'=>'12',
            'ReimpresionLote'=>'28', 'ConsultaBIN'=>'01', 'CancelarBIN'=>'01',
            'PaymentQR'=>'67', 'PaymentRecurrente'=>'41');
        if (!isset($codes[$operation])) { $this->izipayLog('payload_error', array('motivo'=>'operacion no reconocida')); throw new Exception('Operación IZIPAY inválida.'); }
        $payload = array('ecr_aplicacion'=>'POS', 'ecr_transaccion'=>$codes[$operation]);
        if (in_array($codes[$operation], array('01','06','67','41'), true)) {
            $payload['ecr_amount'] = $this->izipayAmount($input['monto'] ?? '');
            $payload['ecr_currency_code'] = (string)($input['moneda'] ?? $config['moneda']);
            if (!in_array($payload['ecr_currency_code'], array('604','840'), true)) throw new Exception('Moneda no admitida.');
        }
        if (in_array($operation, array('CancelPayment','Reimpresion'), true)) {
            $ref = (string)($input['vouNo'] ?? '');
            if (!preg_match('/^[0-9]{1,6}$/D', $ref)) throw new Exception('Se requiere la referencia IZIPAY original (1 a 6 dígitos).');
            $payload['ecr_data_adicional'] = $ref;
        }
        if ($operation === 'ReimpresionLote' && !empty($input['lote'])) {
            if (!preg_match('/^[0-9]{1,4}$/D', (string)$input['lote'])) throw new Exception('Lote inválido.');
            $payload['ecr_data_adicional2'] = (string)$input['lote'];
        }
        if ($operation === 'ConsultaBIN') $payload['ecr_data_adicional3'] = '1';
        if ($operation === 'CancelarBIN') $payload['ecr_data_adicional3'] = '9';
        // Manual section 8.1: let the PINPAD offer card or QR in a single purchase.
        //if (in_array($operation, array('Payment','PaymentQR'), true)) $payload['ecr_data_adicional'] = '0';
        if ($operation === 'PaymentRecurrente') {
            $rules = array('ecr_type_doc_r'=>'/^[1-4]$/D', 'ecr_num_doc_r'=>'/^[a-zA-Z0-9]{5,20}$/D',
                'ecr_celular_r'=>'/^[0-9]{9,20}$/D', 'ecr_product_code_r'=>'/^[a-zA-Z0-9]{1,30}$/D',
                'ecr_product_desc_r'=>'/^.{1,60}$/uD', 'ecr_period_pago_r'=>'/^(1|2|3|6|12)$/D',
                'ecr_campos_adic_r'=>'/^[01]$/D', 'ecr_service_code_r'=>'/^[a-zA-Z0-9]{1,30}$/D');
            foreach ($rules as $field=>$rule) {
                if (!isset($input[$field]) || !preg_match($rule, (string)$input[$field])) throw new Exception('Campo recurrente inválido: '.$field);
                $payload[$field] = (string)$input[$field];
            }
        }
        $this->izipayLog('payload', array('data'=>$this->izipayLogData($payload),
            'campos'=>array_keys($payload)));
        return $payload;
    }

    private function izipayNormalize($data) {
        $print = (string)($data['print_data'] ?? '');
        $parts = explode(chr(14), $print, 2);
        $reference = (string)($data['trace_number'] ?? '');
        $this->izipayLog('normalizar', array('trace_number_recibido'=>$reference !== '', 'partes_voucher'=>count($parts),
            'voucher_bytes'=>strlen($print), 'tiene_tarjeta'=>isset($data['card']) && $data['card'] !== ''));
        if ($reference === '' && preg_match('/\bREF\s*:?\s*([0-9]{1,6})\b/', (string)($data['message'] ?? '').' '.$print, $m)) $reference = $m[1];
        // Explicit allowlist: never return PIN blocks, KSN or EMV tags to Prism.
        return array('provider'=>'IZIPAY', 'response_code'=>$data['response_code'],
            'read_type'=>(string)($data['read_type'] ?? ''),
            'authNumber'=>(string)($data['approval_code'] ?? ''),
            'maskedPAN'=>preg_replace('/[0-9](?=.{4})/', '*', (string)($data['card'] ?? '')),
            'transactionBrand'=>(string)($data['card_id'] ?? 'IZIPAY'), 'cardType'=>'', 'cardApplication'=>'POS',
            'voucherNumber'=>$reference, 'voucherClient'=>count($parts)>1 ? $parts[0] : '',
            'voucherMerchant'=>count($parts)>1 ? $parts[1] : $print,
            'print_data'=>$print, 'imagen_id'=>(string)($data['imagen_id'] ?? '0'),
            'amount'=>(string)($data['amount'] ?? ''), 'currency_code'=>(string)($data['currency_code'] ?? ''),
            'batch_number'=>(string)($data['batch_number'] ?? ''), 'message'=>(string)($data['message'] ?? ''));
    }

    private function izipayExecute($operation) {
        $this->_izipayOperation = $operation;
        $this->_izipayTrace = bin2hex(random_bytes(12));
        $lock = null;
        $journal = null;
        $sent = false;
        $izipayInicio = microtime(true);
        $this->izipayLog('entorno', array('metodo_http'=>$_SERVER['REQUEST_METHOD'] ?? null, 'ip_caja'=>$_SERVER['REMOTE_ADDR'] ?? null,
            'php'=>PHP_VERSION, 'sapi'=>PHP_SAPI, 'curl'=>function_exists('curl_init'), 'zona_horaria'=>date_default_timezone_get()));
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new Exception('Use POST para IZIPAY.');
            $input = $this->izipayInput();
            $this->izipayLog('start', array('request_id'=>isset($input['request_id']) &&
                is_string($input['request_id']) && preg_match('/^[a-zA-Z0-9_-]{16,100}$/D', $input['request_id'])
                ? $input['request_id'] : null));
            $this->izipayLog('input_resumen', $this->izipayInputSummary($input));
            $config = $this->izipayConfig();
            $captureBin = !empty($config['capture_bin']) && $operation === 'PaymentDCC';
            $this->izipayLog('flujo', array('captura_bin'=>$captureBin, 'operacion'=>$operation));
            if ($captureBin) set_time_limit((int)$config['timeout'] * 2 + 30);
            $payload = in_array($operation, array('Login','Test'), true) ? array() : $this->izipayPayload($operation, $input, $config);
            $dir = $config['state_dir'];
            if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new Exception('No se puede crear el directorio de control IZIPAY.');
            $terminal = hash('sha256', $config['base_url']);
            $this->izipayLog('lock_intento', array('state_dir'=>$dir, 'archivo'=>$terminal.'.lock'));
            $lock = fopen($dir.'/'.$terminal.'.lock', 'c');
            if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
                $this->izipayLog('lock_ocupado', array('archivo_abierto'=>(bool)$lock,
                    'motivo'=>$lock ? 'otra operacion IZIPAY en curso en este terminal' : 'no se pudo abrir el archivo de bloqueo'));
                throw new Exception('El terminal IZIPAY está ocupado. Espere antes de continuar.');
            }
            $this->izipayLog('lock_obtenido');
            $financial = in_array($operation, array('Payment','PaymentDCC','CancelPayment','PaymentQR','PaymentRecurrente','Cierre'), true);
            if ($financial) {
                $id = (string)($input['request_id'] ?? '');
                if (!preg_match('/^[a-zA-Z0-9_-]{16,100}$/D', $id)) throw new Exception('Falta identificador único de operación.');
                $journal = $dir.'/'.$terminal.'-'.hash('sha256', $id).'.json';
                $fingerprint = hash('sha256', json_encode($payload));
                $this->izipayLog('journal', array('request_id'=>$id, 'archivo'=>basename($journal),
                    'ya_existe'=>is_file($journal), 'fingerprint'=>substr($fingerprint, 0, 16)));
                if (is_file($journal)) {
                    $previous = json_decode(file_get_contents($journal), true);
                    if (!$previous || ($previous['fingerprint'] ?? '') !== $fingerprint) {
                        $this->izipayLog('journal_conflicto', array('journal_legible'=>(bool)$previous,
                            'fingerprint_anterior'=>substr((string)($previous['fingerprint'] ?? ''), 0, 16),
                            'motivo'=>'mismo request_id con datos distintos (monto/moneda/operacion)'));
                        throw new Exception('Identificador ya utilizado con otros datos.');
                    }
                    $result = $previous['result'];
                    $this->izipayLog('replay', array('estado'=>$result['estado'] ?? null,
                        'response_code'=>$result['response_code'] ?? ($result['msg']['response_code'] ?? null)));
                    if ($this->_izipayLogFailed) $result['log_warning'] = 'No se pudo escribir el log IZIPAY. Revise permisos de la carpeta de logs.';
                    // Explicitly distinguish a stored result from a new terminal operation.
                    header('X-Izipay-Replayed: 1');
                    flock($lock, LOCK_UN); fclose($lock); $lock = null;
                    $this->izipayLog('lock_liberado', array('motivo'=>'respuesta repetida desde journal, no se contacto al terminal'));
                    $this->mostrarRespuesta($this->convertirJson($result), 200);
                    return;
                }
            }
            $this->izipayLog('login_inicio');
            $login = $this->izipayHttp($config, 'login', array('ecr_usuario'=>$config['usuario'], 'ecr_password'=>$config['password']));
            $this->izipayLog('login_resultado', array('resultado'=>$login['resultado'] ?? null, 'token_recibido'=>!empty($login['token']),
                'mensaje'=>$this->izipaySafeText($login['message'] ?? ($login['mensaje'] ?? ''), 300)));
            if (($login['resultado'] ?? '') !== '00' || empty($login['token'])) throw new Exception('Autenticación IZIPAY rechazada.');
            if ($operation === 'Login') {
                $result = array('estado'=>'ok', 'msg'=>'Autenticación IZIPAY correcta.');
            } else {
                // Keep the terminal lock across both phases. A BIN approval is NOT a payment.
                // Prism already supplied the final tender amount; no second amount prompt is needed.
                if ($captureBin) {
                    $binPayload = $payload;
                    $binPayload['ecr_data_adicional3'] = '1';
                    $this->izipayLog('bin_inicio', array('data'=>$this->izipayLogData($binPayload)));
                    try {
                        $bin = $this->izipayHttp($config, 'procesarTransaccion', $binPayload, $login['token']);
                    } catch (Exception $e) {
                        $this->izipayLog('bin_error', array('error'=>$this->izipaySafeText($e->getMessage(), 500)));
                        throw new Exception('No se confirmó la captura de BIN. La compra no fue enviada. Reinicie la captura en el pinpad.');
                    }
                    $this->izipayLog('bin_resultado', array('response_code'=>$bin['response_code'] ?? null,
                        'aprobado'=>($bin['response_code'] ?? '') === '00', 'data'=>$this->izipayLogData($bin)));
                    if (($bin['response_code'] ?? '') !== '00') {
                        throw new Exception('Captura de BIN no aprobada. La compra no fue enviada. '.(string)($bin['message'] ?? 'Reinicie la captura en el pinpad.'));
                    }
                    // Submit immediately, inside IZIPAY's 120-second window after capture.
                    // payload deliberately has no ecr_data_adicional3: it is the FINAL purchase.
                }
                $unknown = array('estado'=>'error', 'indeterminado'=>true, 'msg'=>'Resultado IZIPAY indeterminado. Verifique el terminal y reimprima el comprobante antes de realizar otra operación. No repita el cobro.');
                if ($journal && file_put_contents($journal, json_encode(array('fingerprint'=>$fingerprint,'result'=>$unknown)), LOCK_EX) === false) {
                    $this->izipayLog('journal_error', array('archivo'=>basename($journal), 'motivo'=>'no se pudo escribir el estado indeterminado previo al envio'));
                    throw new Exception('No se pudo guardar el control de la operación.');
                }
                if ($journal) $this->izipayLog('journal_indeterminado_guardado', array('archivo'=>basename($journal)));
                $sent = true;
                $this->izipayLog('envio_operacion', array('resource'=>$operation === 'Test' ? 'test' : 'procesarTransaccion',
                    'nota'=>'desde aqui un error deja el resultado como INDETERMINADO (no repetir cobro)'));
                $data = $this->izipayHttp($config, $operation === 'Test' ? 'test' : 'procesarTransaccion', (object)$payload, $login['token']);
                $this->izipayLog('respuesta_operacion', array('response_code'=>$data['response_code'] ?? null,
                    'response_code_valido'=>isset($data['response_code']) && is_string($data['response_code']) && preg_match('/^[0-9A-Za-z]{2}$/D', $data['response_code']),
                    'aprobado'=>($data['response_code'] ?? '') === '00', 'data'=>$this->izipayLogData($data)));
                if (!isset($data['response_code']) || !is_string($data['response_code']) || !preg_match('/^[0-9A-Za-z]{2}$/D', $data['response_code'])) throw new Exception('Respuesta IZIPAY sin código válido.');
                $result = $data['response_code'] === '00'
                    ? array('estado'=>'ok','msg'=>$this->izipayNormalize($data))
                    : array('estado'=>'error','response_code'=>$data['response_code'],'msg'=>(string)($data['message'] ?? 'Operación rechazada por IZIPAY.'));
                if ($journal) {
                    $journalOk = file_put_contents($journal, json_encode(array('fingerprint'=>$fingerprint,'result'=>$result)), LOCK_EX);
                    $this->izipayLog('journal_resultado_guardado', array('archivo'=>basename($journal), 'ok'=>$journalOk !== false,
                        'estado'=>$result['estado']));
                }
            }
        } catch (Exception $e) {
            $this->izipayLog('excepcion', array('mensaje'=>$this->izipaySafeText($e->getMessage(), 1000),
                'linea'=>$e->getLine(), 'enviado_al_terminal'=>$sent,
                'resultado_devuelto'=>$sent ? 'INDETERMINADO (no repetir cobro)' : 'error'));
            $result = $sent ? $unknown : array('estado'=>'error', 'msg'=>$e->getMessage());
        }
        $this->izipayLog('duracion', array('total_ms'=>(int)round((microtime(true)-$izipayInicio)*1000)));
        $this->izipayLog('finish', array('estado'=>$result['estado'] ?? null,
            'response_code'=>$result['response_code'] ?? null,
            'indeterminado'=>$result['indeterminado'] ?? false,
            'data'=>$this->izipayLogData(is_array($result['msg'] ?? null) ? $result['msg'] : array('message'=>$result['msg'] ?? ''))));
        if ($this->_izipayLogFailed) $result['log_warning'] = 'No se pudo escribir el log IZIPAY. Revise permisos de la carpeta de logs.';
        if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); $this->izipayLog('lock_liberado'); }
        $this->mostrarRespuesta($this->convertirJson($result), 200);
    }

    private function getIzipayLogin() { $this->izipayExecute('Login'); }
    private function getIzipayTest() { $this->izipayExecute('Test'); }
    private function getIzipayPayment() { $this->izipayExecute('Payment'); }
    private function getIzipayPaymentDCC() { $this->izipayExecute('PaymentDCC'); }
    private function getIzipayCancelPayment() { $this->izipayExecute('CancelPayment'); }
    private function getIzipayReimpresion() { $this->izipayExecute('Reimpresion'); }
    private function getIzipayReporteDetallado() { $this->izipayExecute('ReporteDetallado'); }
    private function getIzipayReporteTotales() { $this->izipayExecute('ReporteTotales'); }
    private function getIzipayReporteDetalladoCierre() { $this->izipayExecute('ReporteDetalladoCierre'); }
    private function getIzipayReporteTotalesCierre() { $this->izipayExecute('ReporteTotalesCierre'); }
    private function getIzipayCierre() { $this->izipayExecute('Cierre'); }
    private function getIzipayReimpresionLote() { $this->izipayExecute('ReimpresionLote'); }
    private function getIzipayConsultaBIN() { $this->izipayExecute('ConsultaBIN'); }
    private function getIzipayCancelarBIN() { $this->izipayExecute('CancelarBIN'); }
    private function getIzipayPaymentQR() { $this->izipayExecute('PaymentQR'); }
    private function getIzipayPaymentRecurrente() { $this->izipayExecute('PaymentRecurrente'); }

    private function getPrintVoucherIzipay() {
        $this->_izipayOperation = 'PrintVoucher';
        $this->_izipayTrace = bin2hex(random_bytes(12));
        $this->izipayLog('start');
        $izipayInicio = microtime(true);
        $this->izipayLog('entorno', array('metodo_http'=>$_SERVER['REQUEST_METHOD'] ?? null, 'ip_caja'=>$_SERVER['REMOTE_ADDR'] ?? null,
            'php'=>PHP_VERSION, 'sapi'=>PHP_SAPI, 'so'=>PHP_OS_FAMILY, 'proc_open'=>function_exists('proc_open'),
            'impresora_configurada'=>$this->_izipayPrinterName !== '' ? $this->_izipayPrinterName : '(predeterminada)',
            'papel_mm'=>$this->_izipayPaperWidthMm, 'temp_dir'=>sys_get_temp_dir()));
        $files = array();
        $process = null;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new Exception('Use POST.');
            $input = $this->izipayInput();
            $raw = $input['print_data'] ?? '';
            if (!is_string($raw) || $raw === '' || strlen($raw) > 500000) throw new Exception('Voucher vacío o demasiado grande.');
            $this->izipayLog('print_request', array('data'=>$this->izipayLogData(array('print_data'=>$raw)),
                'imagen_id'=>$this->izipaySafeText($input['imagen_id'] ?? '0', 20)));
            if (PHP_OS_FAMILY !== 'Windows') throw new Exception('La impresión directa requiere PHP en la caja Windows.');
            if (!function_exists('proc_open')) throw new Exception('Habilite proc_open para que PHP pueda imprimir mediante Windows.');
            $script = __DIR__.'/printing/Print-Izipay.ps1';
            if (!is_file($script) || !is_file(__DIR__.'/printing/IzipayPrinter.cs')) throw new Exception('Faltan los archivos de impresión en api-tekappy/printing.');
            $systemRoot = getenv('SystemRoot') ?: 'C:\\Windows';
            $powershell = $systemRoot.'\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
            $this->izipayLog('print_archivos', array('script'=>$script, 'script_existe'=>is_file($script),
                'cs_existe'=>is_file(__DIR__.'/printing/IzipayPrinter.cs'), 'powershell'=>$powershell, 'powershell_existe'=>is_file($powershell)));
            if (!is_file($powershell)) throw new Exception('No se encontró Windows PowerShell.');
            $payload = json_encode(array('print_data'=>$raw,
                'imagen_id'=>(string)($input['imagen_id'] ?? '0'),
                'printer_name'=>$this->_izipayPrinterName,
                'paper_width_mm'=>$this->_izipayPaperWidthMm), JSON_UNESCAPED_UNICODE);
            if ($payload === false) throw new Exception('El voucher no contiene texto UTF-8 válido.');
            // Data travels through a private temporary input file, never shell command text.
            // Output files avoid blocking pipe reads on Windows and permit a bounded timeout.
            for ($i = 0; $i < 3; $i++) {
                $file = tempnam(sys_get_temp_dir(), 'izp_');
                if ($file === false) throw new Exception('No se pudo crear el archivo temporal de impresión.');
                $files[] = $file;
            }
            if (file_put_contents($files[0], $payload) === false) throw new Exception('No se pudo preparar el voucher.');
            $command = array($powershell, '-NoLogo', '-NoProfile', '-NonInteractive',
                '-WindowStyle', 'Hidden', '-ExecutionPolicy', 'Bypass', '-File', $script);
            $process = proc_open($command, array(0=>array('file',$files[0],'r'),
                1=>array('file',$files[1],'w'), 2=>array('file',$files[2],'w')), $pipes,
                __DIR__, null, array('bypass_shell'=>true, 'suppress_errors'=>true));
            if (!is_resource($process)) { $this->izipayLog('print_proceso_error', array('motivo'=>'proc_open no devolvio un proceso')); throw new Exception('No se pudo iniciar el proceso local de impresión.'); }
            $this->izipayLog('print_proceso_iniciado', array('payload_bytes'=>strlen($payload)));
            $printInicio = microtime(true);
            $deadline = microtime(true) + 60;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) break;
                if (microtime(true) >= $deadline) {
                    $this->izipayLog('print_timeout', array('segundos'=>60, 'pid'=>$status['pid'] ?? null,
                        'stderr'=>$this->izipaySafeText(@file_get_contents($files[2]), 1500)));
                    proc_terminate($process);
                    throw new Exception('Windows no confirmó la impresión a tiempo. Revise la cola antes de reimprimir; el pago no se repite.');
                }
                usleep(100000);
            } while (true);
            proc_close($process); $process = null;
            $printStdout = (string)@file_get_contents($files[1]);
            $printStderr = (string)@file_get_contents($files[2]);
            $this->izipayLog('print_proceso_fin', array('exitcode'=>$status['exitcode'] ?? null,
                'duracion_ms'=>(int)round((microtime(true)-$printInicio)*1000),
                'stdout'=>$this->izipaySafeText(trim($printStdout), 1500),
                'stderr'=>$printStderr !== '' ? $this->izipaySafeText(trim($printStderr), 1500) : null));
            $result = json_decode(trim(file_get_contents($files[1])), true);
            if (!is_array($result) || !isset($result['estado'])) throw new Exception('No se pudo confirmar la impresión local. Verifique permisos de PHP/PowerShell y la cola de Windows antes de reimprimir.');
            if (($status['exitcode'] ?? 1) !== 0 || $result['estado'] !== 'ok') {
                throw new Exception((string)($result['msg'] ?? 'Falló la impresión local. Revise la cola de Windows.'));
            }
        } catch (Exception $e) {
            $this->izipayLog('excepcion', array('mensaje'=>$this->izipaySafeText($e->getMessage(), 1000), 'linea'=>$e->getLine()));
            $result = array('estado'=>'error','msg'=>$e->getMessage());
        } finally {
            if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            foreach ($files as $file) if (is_file($file)) unlink($file);
        }
        // Success means accepted by the spooler, not proof that paper has physically printed.
        $this->izipayLog('duracion', array('total_ms'=>(int)round((microtime(true)-$izipayInicio)*1000)));
        $this->izipayLog('finish', array('estado'=>$result['estado'],
            'data'=>$this->izipayLogData(array('message'=>$result['msg'] ?? ''))));
        if ($this->_izipayLogFailed) $result['log_warning'] = 'No se pudo escribir el log IZIPAY. Revise permisos de la carpeta de logs.';
        $this->mostrarRespuesta($this->convertirJson($result), 200);
    }

}  

$api = new Api();
$api->procesarLLamada();  

?>
