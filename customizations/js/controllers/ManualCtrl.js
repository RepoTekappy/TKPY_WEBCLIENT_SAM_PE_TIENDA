//***V.1.0***
prismApp.controller("ManualModalCtrl", ["$http", "$q", "$log","$scope", "modalManualService","Toast","$window","ModelService","prismSessionInfo","NotificationService", "ExternalDataService", "modalService", function ($http, $q, $log,$scope, modalManualService,Toast,$window,ModelService,prismSessionInfo,NotificationService, ExternalDataService, modalService) {
 
	$scope.loading = false; // bandera de carga
	$scope.resultado = "";
	$scope.ncaja = "";
	$scope.tipo_doc = "";
	$scope.doc_sid = "";

	var textarea = angular.element(document.getElementById('resultado'));

	textarea.on('input', function () {
	$scope.$applyAsync(function () {
		$scope.modalOptions.resultado = textarea.val();
	});
	});

	$scope.obtenerDatosBBDD = function(pos_flag){
		$scope.loading = true; // mostrar pantalla de carga

		var reqSettings = {
			url: "/api-arpis/Api.php?url=getDatosManual",
			method: "POST",
			dataType: "json",
			params: {"pos_flag": pos_flag},
			headers: { 
				"accept":"text/json; charset=ISO-8859-1;", 
				"auth-session":sessionStorage.getItem("PRISMAUTH")
			}
		};

		$http(reqSettings).then(function(response){
			var dataResponse = response.data;

			$scope.$applyAsync(function() {
				$scope.puntoVenta = dataResponse[0].PUNTO_VENTA;
				$scope.cbte_nro   = dataResponse[0].FOLIO;
			});
		}).catch(function(err){
			console.error("Error obteniendo datos:", err);
			Toast.Error("Error", "No se pudieron obtener los datos");
		}).finally(function(){
			$scope.loading = false; // ocultar pantalla de carga
		});
	}

	$scope.obtenerFolioDocRef = async function (sid){
		var data = await ModelService.get('Document', { sid: sid });

		var doc;
		var folio;
		var fecha;
		var posflag_num;
		var posflag_nombre;

		if (!data || !data.length) {
			var reqDocRef = {
				url: "/api-arpis/Api.php?url=getDocumentoRefConRef",
				method: "POST",
				dataType: "json",
				contentType: 'application/json',
				params: { 
					"sid": sid,
					"auth-session":sessionStorage.getItem("PRISMAUTH")
				},
				headers: { 
					"accept":"text/json; charset=ISO-8859-1;", 
					"auth-session":sessionStorage.getItem("PRISMAUTH")
				}
			};


			var response = await $http(reqDocRef);
			var responseData = response.data;
			var jsonCredentials = angular.fromJson(responseData);

				
			folio = jsonCredentials[0].TRACKING_NO;
			fecha = jsonCredentials[0].CUSTOM7;
			posflag_num = jsonCredentials[0].POS_FLAG1.substring(0, 2);
			posflag_nombre = jsonCredentials[0].POS_FLAG1.substring(3);
			
		}else{
			doc = data[0];
			folio = doc.tracking_number;
			fecha = doc.custom7;
			posflag_num = doc.pos_flag1.substring(0, 2);
			posflag_nombre = doc.pos_flag1.substring(3);
		}

		return {
			folio,
			fecha,
			posflag_num,
			posflag_nombre
		};
	}

	$scope.numeroALetras = function numeroALetras(num) {
		const UNIDADES = [
			'', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve',
			'diez', 'once', 'doce', 'trece', 'catorce', 'quince',
			'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve'
		];

		const DECENAS = [
			'', '', 'veinte', 'treinta', 'cuarenta', 'cincuenta',
			'sesenta', 'setenta', 'ochenta', 'noventa'
		];

		const CENTENAS = [
			'', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos',
			'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'
		];

		if (isNaN(num)) return 'VALOR NO VÁLIDO';

		const convertirEntero = (n) => {
			if (n === 0) return '';
			if (n === 100) return 'cien';
			if (n < 20) return UNIDADES[n];
			if (n < 100) {
			const d = Math.floor(n / 10);
			const u = n % 10;
			return DECENAS[d] + (u > 0 ? (d === 2 ? 'i' : ' y ') + UNIDADES[u] : '');
			}
			if (n < 1000) {
			const c = Math.floor(n / 100);
			const r = n % 100;
			return CENTENAS[c] + (r > 0 ? ' ' + convertirEntero(r) : '');
			}
			if (n < 1000000) {
			const m = Math.floor(n / 1000);
			const r = n % 1000;
			const miles = (m === 1 ? 'mil' : convertirEntero(m) + ' mil');
			return miles + (r > 0 ? ' ' + convertirEntero(r) : '');
			}
			if (n < 1000000000) {
			const mi = Math.floor(n / 1000000);
			const r = n % 1000000;
			const millones = (mi === 1 ? 'un millón' : convertirEntero(mi) + ' millones');
			return millones + (r > 0 ? ' ' + convertirEntero(r) : '');
			}
			return 'número demasiado grande';
		};

		// --- Separar parte entera y decimal ---
		const partes = num.toString().split('.');
		const entero = parseInt(partes[0], 10);
		const decimal = partes[1]
			? partes[1].padEnd(2, '0').substring(0, 2)
			: '00';

		// --- Convertir a texto ---
		let texto = convertirEntero(entero).replace(/\s+/g, ' ').trim();
		if (texto === '') texto = 'cero';

		// --- Armar formato final ---
		texto = `${texto.toUpperCase()} Y ${decimal}/100`;

		return texto;
	}
	
	$scope.generaTrama = async function generaTrama(){
		try{
			$scope.modalOptions.loading = true;
			var doc = angular.element(document.querySelector('#manual')).scope().$parent.$parent.$parent.$parent.$parent.document;

			$scope.doc_sid = doc.sid;

			var dni = doc.bt_info1;
			var info2 = doc.bt_info2 === 'PN' ? 1 : doc.bt_info2;
			var posflag = doc.pos_flag1;
			var posflag_num = doc.pos_flag1.substring(0, 2);
			var posflag_nombre = doc.pos_flag1.substring(3);
			var monto_net = (doc.transaction_total_amt - doc.transaction_total_tax_amt).toFixed(2);
			var tax_amt = doc.transaction_total_tax_amt;
			var monto_total = doc.transaction_total_amt;
			var cust_name = doc.bt_first_name;
			var cust_lastname = doc.bt_last_name;
			var cust_dir = doc.bt_address_line1;
			var store_name = doc.store_name;
			var store_zip = doc.store_address_zip;
			var emp_name = doc.employee1_full_name;
			var monto_total_letras = $scope.numeroALetras(Math.abs(doc.transaction_total_amt));


			var folio_nc = "";
			var fecha_nc = "";
			var datos_ref = "";

			if(posflag_num == '07'){
				if(scope.document.ref_sale_sid){
					datos_ref = await obtenerFolioDocRef(scope.document.ref_sale_sid);
					folio_nc = datos_ref.folio;
					fecha_nc = datos_ref.fecha;
					posflag_num = datos_ref.posflag_num;
					posflag_nombre = datos_ref.posflag_nombre;
				}else{
					tipo_ref = sessionStorage.getItem("tipo_ref");
					doc_ref = sessionStorage.getItem("doc_ref");
					fechaSession_ref = sessionStorage.getItem("fecha_ref");
					pos_ref = sessionStorage.getItem("pos_ref");

					// Verificar que todas existen y no están vacías
					if (tipo_ref && doc_ref && fechaSession_ref && pos_ref) {
						folio = doc_ref;
						fecha_ref = fechaSession_ref;
						posflag_num = tipo_ref;
						posflag_nombre = pos_ref;

						sessionStorage.removeItem("tipo_ref");
						sessionStorage.removeItem("doc_ref");
						sessionStorage.removeItem("fecha_ref");
						sessionStorage.removeItem("pos_ref");

					}else{
						Toast.Error("Error", "No se encontraron datos de referencia");
						deferred.reject();
					}
				}
			}

			monto_net = Math.abs(parseFloat(monto_net || 0));
			tax_amt = Math.abs(parseFloat(tax_amt || 0));
			monto_total = Math.abs(parseFloat(monto_total || 0));
			var res;

			let tipo_nc = '';
			let texto_nc = '';
			let re_nc = '';
			let clob_respuesta = '';
			let total_qty = 0;
			
			if ((folio_nc || '').trim() !== '') {
				tipo_nc = '06';
				texto_nc = 'Devolucion Total';
				re_nc = `RE|${folio_nc}|${fecha_nc}|${posflag_num}|${posflag_nombre}|`;
			}


			const tipo_doc = posflag.substring(0, 2);
			let mensajeExtra = '';

			let nombre_completo = `${cust_name || ''} ${cust_lastname || ''}`.trim();
			if (!nombre_completo) nombre_completo = '-';

			var datosStore = await ModelService.get('Store', {sid: doc.store_uid})

			let codigo_sovos = '0101';
			switch (posflag) {
				case '01 Fact Tax Free':
				re_nc = 'FP|FormaPago|Contado||';
				codigo_sovos = '2106';
				mensajeExtra = 'PESD|1|TAX FREE';
				break;
				case '01 Factura Elect.':
				re_nc = 'FP|FormaPago|Contado||';
				codigo_sovos = '0101';
				break;
			}

			const now = new Date();
			const fechaHoy = $scope.fecha.toISOString().split('T')[0];
			const horaActual = now.toTimeString().slice(0, 8);

			// ====== CABECERA ======
			let cabecera =
				`EN|${tipo_doc}|${$scope.folio}|${tipo_nc}|${folio_nc || ''}|${texto_nc}|${fechaHoy}|PEN|` +
				`20551938353|6|SAMSONITE PERU S.A.C.|SAMSONITE PERU S.A.C.|` +
				`${store_zip || '100000'}|${datosStore[0].address1}|` +
				`${datosStore[0].udf5_string}|${datosStore[0].udf5_string}|${datosStore[0].address2}|` +
				`${dni || '0'}|${info2 || '0'}|${nombre_completo}|${cust_dir || '-'}|` +
				`${monto_net.toFixed(2)}|${tax_amt.toFixed(2)}|0|0|${monto_total.toFixed(2)}|| |` +
				`${dni || '0'}|${info2 || '0'}||PE|||||\n` +
				`ENEX|2.1|${codigo_sovos}||| |${fechaHoy}|${horaActual}|0000|${monto_total.toFixed(2)}|\n` +
				`DN|1|1000|${(monto_total_letras || '').trim()} NUEVOS SOLES|\n`;

			// ====== DETALLE ======




			const items = doc.items;

			for (const item of items) {
				total_qty += parseFloat(item.quantity);

				if (posflag === '01 Fact Título Grat.') {
				cabecera +=
					`DE|${item.item_pos}|${Number(item.price).toFixed(2)}|NIU|${item.quantity}|` +
					`${Number((item.price * item.quantity)-(item.tax_amount * item.quantity)).toFixed(2)}|${item.alu}|02|0|` +
					`${Number((item.price * item.quantity)-(item.tax_amount * item.quantity)).toFixed(2)}|\n` +
					`DEDI|${item.item_description1}|${item.item_description1}|||||||\n` +
					`DEIM|0|${Number(item.ORDEN_NETO_TOTAL).toFixed(2)}|${Number(item.TAX_TOTAL).toFixed(2)}|` +
					`18.00||11|9996|GRA|FRE|\n`;
				} else {
				cabecera +=
					`DE|${item.item_pos}|${Number(item.price).toFixed(2)}|NIU|${item.quantity}|` +
					`${Number((item.price * item.quantity)-(item.tax_amount * item.quantity)).toFixed(2)}|${item.alu}|01|` +
					`${Number(item.price - item.tax_amount).toFixed(2)}||${Number((item.price * item.quantity)-(item.tax_amount * item.quantity)).toFixed(2)}|||||\n` +
					`DEDI|${item.item_description1}|${item.item_description2}|||||||\n` +
					`DEIM|${Number(item.tax_amount * item.quantity).toFixed(2)}|${Number((item.price * item.quantity)-(item.tax_amount * item.quantity)).toFixed(2)}|` +
					`${Number(item.tax_amount * item.quantity).toFixed(2)}|18.00||10||1000|IGV|VAT|\n`;
				}
			}

			// ====== LEYENDA ======
			let leyenda;
			if (posflag === '01 Fact Título Grat.') {
				leyenda = `DI|0|${tax_amt.toFixed(2)}|9996|GRA|FRE|${monto_net.toFixed(2)}|\n` +
					`${re_nc}\n` +
					`PE|ValorIGV|18\n` +
					`PE|PagWeb|asp403r.paperless.com.pe/comprobanteSamsonite/\n` +
					`PE|NomSuc|${store_name}\n` +
					`PE|DirSuc1|${datosStore[0].address1}\n` +
					`PE|DirSuc2|${datosStore[0].address2}\n` +
					`PE|DirSuc3|${datosStore[0].address3}\n` +
					`PE|NroCaja|1\n` +
					`PE|HoraEmision|${horaActual}\n` +
					`PE|Cajero|${emp_name}\n` +
					`PE|TotUnid|${total_qty}\n` +
					`PE|SubTotal|${monto_net.toFixed(2)}\n` +
					`PE|Pagado|${monto_total.toFixed(2)}\n` +
					`PE|Vuelto|0.00\n` +
					`PES|MensajesAt\n` +
					`PESD|1|********************************************************\n` +
					(mensajeExtra ? `${mensajeExtra}\n` : '') +
					`PESD|2|POLITICA DE CAMBIO Y DEVOLUCION DE PRODUCTO\n` +
					`PESD|3|Todo cambio de producto se efectuara presentando el\n` +
					`PESD|4|ticket original hasta 07 dias despues de la compra.\n` +
					`PESD|5|La mercaderia se debe encontrar en perfecto estado, con\n` +
					`PESD|6|etiqueta y empaque original\n` +
					`PESD|7|********************************************************\n` +
					`PESD|8|No realizamos reembolsos de dinero. Se proceder a\n` +
					`PESD|9|realizar una nota de credito que podra ser utilizada\n` +
					`PESD|10|hasta 03 meses despues, en cualquiera de nuestras\n` +
					`PESD|11|sucursales\n` +
					`PESD|12|********************************************************\n` +
					`PESD|13|La garantia se hara efectiva unicamente por defectos de\n` +
					`PESD|14|fabricacion en el plazo correspondiente a cada producto.\n` +
					`PESD|15|\"Gracias por su compra\"\n` +
					`PESD|16|Visitanos en : www.samsonite.pe\n` +
					`PESD|17|Siguenos en Facebook: Samsonite America Latina\n` +
					`PESD|18|Para descargar su comprobante de pago, visitar:\n` +
					`PESD|19|http://asp403r.paperless.com.pe/comprobanteSamsonite/\n` +
					`PESD|20|********************************************************\n` +
					`PESD|21|DATOS DE SERVICIO TECNICO\n` +
					`PESD|22|Av. Encalada 1388, Of 505, Santiago de Surco, Lima\n` +
					`PESD|23|Telefonos 51 1 637 1502 | 51 1 637 1503\n` +
					`PESD|24|*******************************************************`;
			} else {
				leyenda = `DI|${tax_amt.toFixed(2)}|${tax_amt.toFixed(2)}|1000|IGV|VAT|${monto_net.toFixed(2)}|\n` +
					`${re_nc}\n` +
					`PE|ValorIGV|18\n` +
					`PE|PagWeb|asp403r.paperless.com.pe/comprobanteSamsonite/\n` +
					`PE|NomSuc|${store_name}\n` +
					`PE|DirSuc1|${datosStore[0].address1}\n` +
					`PE|DirSuc2|${datosStore[0].address2}\n` +
					`PE|DirSuc3|${datosStore[0].address3}\n` +
					`PE|NroCaja|1\n` +
					`PE|HoraEmision|${horaActual}\n` +
					`PE|Cajero|${emp_name}\n` +
					`PE|TotUnid|${total_qty}\n` +
					`PE|SubTotal|${monto_net.toFixed(2)}\n` +
					`PE|Pagado|${monto_total.toFixed(2)}\n` +
					`PE|Vuelto|0.00\n` +
					`PES|MensajesAt\n` +
					`PESD|1|********************************************************\n` +
					(mensajeExtra ? `${mensajeExtra}\n` : '') +
					`PESD|2|POLITICA DE CAMBIO Y DEVOLUCION DE PRODUCTO\n` +
					`PESD|3|Todo cambio de producto o devolución se efectuará presentando el ticket original hasta 30 días después de la compra.\n` +
					`PESD|4|La mercadería se debe encontrar en perfecto estado, con etiqueta y empaque original.\n` +
					`PESD|5|********************************************************\n` +
					`PESD|6|Visitanos en: www.samsonite.pe\n` +
					`PESD|7|Siguenos en Facebook: Samsonite Peru Latina\n` +
					`PESD|8|Para descargar su comprobante de pago, visitar:\n` +
					`PESD|9|http://asp403r.paperless.com.pe/comprobanteSamsonite/\n` +
					`PESD|10|********************************************************\n` +
					`PESD|11|DATOS DE SERVICIO TÉCNICO\n` +
					`PESD|12|${datosStore[0].address1}${datosStore[0].address2}\n` +
					`PESD|13|Telefonos 51 1 637 1502 | 51 1 637 1503\n` +
					`PESD|14|*******************************************************`;
			}

			cabecera += leyenda;

			var reqSettings = {
				url: "/api-arpis/Api.php?url=getConfiguracion",
				method: "POST",
				dataType: "json",
				contentType: 'application/json',
				params: {
					"opc": "NUMERO_CAJA",
				},
				headers: {
					"accept": "application/json; charset=utf-8;",
					"Access-Control-Allow-Origin": "*"
				}
			};
			var respuestaConf = await $http(reqSettings);

			$scope.ncaja = respuestaConf.data[0].VALOR;
			$scope.tipo_doc = tipo_doc;

			const tramaCompleta = `@**@2\t0\t20551938353\t${respuestaConf.data[0].VALOR}\t${tipo_doc}\t${cabecera}\t1*@@*`;
			$scope.resultado = tramaCompleta;
			$scope.modalOptions.loading = false;

			$scope.modalOptions.resultado = $scope.resultado;
			$scope.modalOptions.tipo_doc = $scope.tipo_doc;
			$scope.modalOptions.ncaja = $scope.ncaja;
			$scope.modalOptions.folio = $scope.folio;

		} catch (err) {
			console.error(err);
		}
	}

	$scope.CargarDatosManual = function(tipoDoc){
		
		$scope.obtenerDatosBBDD(tipoDoc);
		
	}

	angular.element(document).ready(function () {
		var document_data = angular.element(document.querySelector('#manual')).scope().$parent.$parent.$parent.$parent.$parent.document

		$scope.$apply(function() {
			$scope.folio = document_data.tracking_number;
			$scope.fecha = new Date();
			$scope.fecha.setDate($scope.fecha.getDate() - 1);
		});
		
	});

	$scope.login = function(){
		var modalOptions = {
			closeButtonText: 'CANCELAR',
			actionButtonText: 'OK',
			bodyText: `
			<div class="container-fluid">
			<div class="row">
			<div class="form-group">
				<div class="col-xs-12">
				<p class="form-control-static">
				<span data-translate="2213">Favor ingrese su nombre de usuario y una contraseña para permitir el acceso.</span>
				</p>
				</div>
			</div>
			<div class="form-group">
			<br>
				<label class="col-xs-4 text-right">
				<span data-translate="1011">Nombre de usuario</span>:
				</label>
				<div class="col-xs-8">
				<input type="text" name="overrideUser" id="overrideUser" class="form-control" ng-required="true" ng-model="form.username" />
				</div>
			</div>
			<div class="col-xs-4 text-right">
				<p class="form-control-static">
				<br>
				<strong><span data-translate="1212">Contraseña</span>:</strong>
				</p>
			</div>
			<div class="col-xs-8">
				<br>
				<input type="password" autocomplete="off" name="overridePassword" id="overridePassword" class="form-control" ng-keydown="onEnterKeyPress($event)" ng-required="true" ng-model="form.password" />
			</div>
			</div>
			<label class="control-label"></label>
			</div>`,
			headerText: "Permisos - Reenvio SOVOS"
		};

		modalService.showModal({}, modalOptions).then(function(confirm){
			if(confirm == "Si"){
				var username = document.getElementById('overridePassword').value;
				var password = document.getElementById('overrideUser').value;

				if(username == 'sysadmin' && password == 'sysadmin'){
					$scope.CargarModalManual();
				}else{
					Toast.Error("Error", "Usuario y/o contraseña incorrectos");
				}
			}
		});

		
	}

	

	$scope.CargarModalManual= function(){
    var d = $q.defer();
	var modalOptions = {
		closeButtonText: 'Cancelar',
		actionButtonText: 'Continuar',
		headerText: 'Reenvio SOVOS',
		bodyText1: 'Indique la siguiente información: ' ,
		DocSID:$scope.document.sid,
		scope:$scope,
	};

	modalManualService.showModal({}, modalOptions)
		.then(function (resultContinuar) {
			if (resultContinuar=="Si") 
			{
				d.resolve();
			}
			else
			{
				d.reject();
			}

  		});
	}
}]);