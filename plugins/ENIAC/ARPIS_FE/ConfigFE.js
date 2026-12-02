/**
 * V.1.0
 * ButtonHook corre antes de Print/Update de Document
 * Procesa de forma especial los documentReturn
 * Para enviar DTE a ARPIS
 */
ButtonHooksManager.addHandler(['before_navPosTenderUpdateOnly','before_navPosTenderPrintUpdate'],
  async function($q,$log,$uibModal, ExternalDataService,ModelService,$http, Toast,modalNCReqInfService,PrintersService,ModelService2,alertService, NotificationService) {
	console.log("estoy dentro de antes del print")
	var deferred = $q.defer();
	var NroCopia=1;
	var DocType;
	var proceso = "";
	
	scope = ExternalDataService.scope; 

	switch(scope.document.pos_flag1)
	{
		case "01 Fact Tax Free": 
			DocType='1';
			blnNotificar=true;
			proceso = "FACT_TAX_FREE"
			break;
		case "01 Fact Título Grat.": 
			DocType='2';
			blnNotificar=true;
			proceso = "FACT_TITULO_GRAT"
			break;
		case "01 Factura Elect.": 
			DocType='3';
			blnNotificar=true;
			proceso = "FACT_ELECT"
			break;
		case "01 Factura de Cont.": 
			DocType='4';
			blnNotificar=false;
			proceso = "FACT_CONT"
			break;
		case "03 Boleta Venta Cont": 
			DocType='5';
			blnNotificar=false;
			proceso = "BOLETA_CONT"
			break;
		case "03 Boleta Venta E.": 
			DocType='6';
			blnNotificar=true;
			proceso = "BOLETA_ELECT"
			break;
		case "07 NC Electrónica": 
			DocType='7';
			blnNotificar=true;
			proceso = "NC_ELECT"
			break;
		case "07 NC de Cont.": 
			DocType='8';
			blnNotificar=false;
			proceso = "NC_CONT"
			break;
		
	}

	function logFact(mensaje){
		var reqSettings = {
			url: "/api-arpis/Api.php?url=logVentas",
			method: "POST",
			dataType: "json",
			contentType: 'application/json',
			params: {
				"condicion": "facturacion",
				"msg": mensaje,
			},
			headers: {
				"accept": "application/json; charset=utf-8;",
				"Access-Control-Allow-Origin": "*"
			}
		  };

		$http(reqSettings);
	}

	function logVenta(mensaje){
		var reqSettings = {
			url: "/api-arpis/Api.php?url=logVentas",
			method: "POST",
			dataType: "json",
			contentType: 'application/json',
			params: {
				"condicion": "venta",
				"msg": mensaje,
			},
			headers: {
				"accept": "application/json; charset=utf-8;",
				"Access-Control-Allow-Origin": "*"
			}
		  };

		$http(reqSettings);
	}
	
	function updateInvoice(scope, $q, tracking_number, cae)
	{
		var deferred = $q.defer();
		var promise = deferred.promise;


		let serie = tracking_number.split("-")[0];
		let fiscalDocNo = tracking_number.split("-")[0];
		let foliocompleto = tracking_number.replace(/-/g, "");
		console.log("serie "+ serie);
		console.log("foliocompleto "+ foliocompleto);
		
		ModelService.get('Document', { sid: scope.document.sid })
		.then(function(invoiceDoc)
		{
			scope.document = invoiceDoc[0];
			scope.document.customer_field = serie;
			scope.document.udf_clob1 = cae;
			scope.document.tracking_number = foliocompleto;
			scope.document.fiscal_document_number = fiscalDocNo;
		
			
			scope.document.save().then(function(data)
			{
				deferred.resolve(true);
			});
		}, function(){deferred.reject('');
		});
		
		return promise;			
	}
		
	function SearchInfoOriginalDocument(scope,$q,invc_sid){
		var deferredOD = $q.defer();
		var promiseOD= deferredOD.promise;
		var headers;
		var incluirColCentral;
		if (scope.prefs.centrals_returns_enabled) {
			headers = {'Centrals-Mode': 'Primary'};
			incluirColCentral=',from_centrals';
		}
		$log.log( new Date().getHours()+ ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - Buscando Info Doc Original en PRISM");

		ModelService.get('Document', { 
			cols:'tracking_number,POS_flag1,CREATED_DATETIME,store_code,workstation_number'+ incluirColCentral ,
			filter: 'sid,eq,'+invc_sid
		}, headers).then(function(invoiceDocOD){
			if (invoiceDocOD.length==0)
			{
				$log.log( new Date().getHours()+ ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - No encontro Info Doc Original SID:" + invc_sid);

				deferredOD.reject('Error buscando el documento original de la Nota de Cr\u00E9dito. No se encontro');
				
			}
			else
			{
				var invcOriginal = invoiceDocOD[0];
				var TipoDocOrig=invcOriginal.pos_flag1.substring(0,2);
				$log.log( new Date().getHours()+ ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - Encontro Info Doc Original SID:" + invc_sid + ", Tipo Doc Orig:" + TipoDocOrig +  ", Tienda:" + invcOriginal.store_code + ", Folio:" + invcOriginal.tracking_number +  ", Fecha:" + invcOriginal.created_datetime);
				var dateSinHora= invcOriginal.created_datetime.replace('T',' ').split(' ')[0];
				$log.log( new Date().getHours()+ ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - fecha sin hora:" + dateSinHora);
				//var dateDoc = new Date(dateSinHora);

				//dateDoc = new Date(dateSinHora.split('/')[2]+'-'+dateSinHora.split('/')[1]+'-'+dateSinHora.split('/')[0]);

				//var dateDocFormated= dateDoc.getFullYear() +'-' + (dateDoc.getMonth()+1).toString().padStart(2, "0") +'-' + dateDoc.getDate().toString().padStart(2, "0");
				var dateDocFormated="";
				var dateDocFormatedV9="";
				var caractersplit="";
				if (dateSinHora.indexOf("-")>0)//Hora com -
					caractersplit="-";
				else
					caractersplit="/";

				
				if (dateSinHora.split(caractersplit)[2].length==4)//la fecha viene con el año al final
				{
					if(dateSinHora.split(caractersplit)[1].padStart(2, "0") <= 12 ){
						dateDocFormated= dateSinHora.split(caractersplit)[2] +'-' + dateSinHora.split(caractersplit)[1].padStart(2, "0") +'-' + dateSinHora.split(caractersplit)[0].padStart(2, "0");
						dateDocFormatedV9= dateSinHora.split(caractersplit)[0].padStart(2, "0")  +'/' + dateSinHora.split(caractersplit)[1].padStart(2, "0") +'/' + dateSinHora.split(caractersplit)[2];
					}else{
						dateDocFormated= dateSinHora.split(caractersplit)[2]  +'-' + dateSinHora.split(caractersplit)[0].padStart(2, "0")+'-' + dateSinHora.split(caractersplit)[1].padStart(2, "0");
						dateDocFormatedV9= dateSinHora.split(caractersplit)[0].padStart(2, "0")   +'/' + dateSinHora.split(caractersplit)[2]+'/' + dateSinHora.split(caractersplit)[1].padStart(2, "0");
					
					}
				}
				else
				{
					if(dateSinHora.split(caractersplit)[1].padStart(2, "0") <= 12){
					
						dateDocFormated= dateSinHora.split(caractersplit)[0] +'-' + dateSinHora.split(caractersplit)[1].padStart(2, "0") +'-' + dateSinHora.split('-')[2].padStart(2, "0");
						dateDocFormatedV9= dateSinHora.split(caractersplit)[2].padStart(2, "0")  +'/' + dateSinHora.split(caractersplit)[1].padStart(2, "0") +'/' + dateSinHora.split('-')[0];
					}else{
						dateDocFormated= dateSinHora.split(caractersplit)[0]  +'-' + dateSinHora.split('-')[2].padStart(2, "0")+'-' + dateSinHora.split(caractersplit)[1].padStart(2, "0");
						dateDocFormatedV9= dateSinHora.split(caractersplit)[2].padStart(2, "0")   +'/' + dateSinHora.split('-')[0]+'/' + dateSinHora.split(caractersplit)[1].padStart(2, "0");
					}	
				}

					
				
				
				

				$log.log( new Date().getHours()+ ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - Despues de Formatear fecha:" + dateDocFormated);
				//var dateDocFormatedV9= (dateDoc.getMonth()+1).toString().padStart(2, "0")  +'/' + dateDoc.getDate().toString().padStart(2, "0") + '/' + dateDoc.getFullYear();

				

				//var result = TipoDocOrig+String.fromCharCode(165)+invcOriginal.tracking_number+String.fromCharCode(165)+dateDocFormated+String.fromCharCode(165)+invcOriginal.pos_flag1+String.fromCharCode(165)+invcOriginal.store_code+String.fromCharCode(165)+invcOriginal.workstation_number+String.fromCharCode(165)+dateDocFormatedV9; 
				var result = TipoDocOrig+";"+invcOriginal.tracking_number+";"+dateDocFormated+";"+invcOriginal.pos_flag1+";"+invcOriginal.store_code+";"+invcOriginal.workstation_number+";"+dateDocFormatedV9;
				deferredOD.resolve(result);
			}
		},function(){deferredOD.reject('Error buscando el documento original de la Nota de Cr\u00E9dito');});

	return promiseOD;
	}

	function ValidateIfReqInfoDocOriginal(scope,$q,DocType){
		var deferredIDO= $q.defer();
		var promiseIDO= deferredIDO.promise;

		if (DocType=='01') //VERIFICAR SI TIENE INFO DEL DOC ORIGINAL
		{
			
			if (scope.document.ref_sale_sid == "")
			{
				if (scope.document.comment1!='')//ES UNA DEVOLUCION DE IRS
				{
					//REF;39 BOLETA ELECT;2884667;1;121;18/07/2023;MPOnline
					Comment1=scope.document.comment1;
					//39;546;2023-07-18;39 BOLETA ELECT;;;07/18/2023
					var fechaFormatoAnoMesDia= Comment1.split(';')[5].split('/')[2] + '-' + Comment1.split(';')[5].split('/')[1]  + '-' + Comment1.split(';')[5].split('/')[0] 
					deferredIDO.resolve(Comment1.split(';')[1].substring(0,2)+ ";"+ Comment1.split(';')[2]+ ";"+fechaFormatoAnoMesDia+ ";"+ Comment1.split(';')[1]+ ";"+Comment1.split(';')[4]+ ";"+Comment1.split(';')[3]+ ";"+Comment1.split(';')[5]);
				}
				else//NO ES UNA DEVOLUCION DE IRS
				{
						var modalOptions = {
						closeButtonText: 'Cancelar',
						actionButtonText: 'Continuar',
						headerText: 'Solicitud de informaci\u00F3n adicional Nota de Cr\u00E9dito',
						bodyText1: 'Esta Nota de Cr\u00E9dito no posee los datos de la Factura Original. Por favor complete los siguientes datos. ' 
					};
					
					modalNCReqInfService.showModal({}, modalOptions)
					.then(function (resultContinuar) {
						if (resultContinuar.split(';')[0]=="Si") 
						{
							var dateDocOrig = new Date(resultContinuar.split(';')[3]);
							var dateDocFormated= dateDocOrig.getFullYear() +'-' + (dateDocOrig.getMonth()+1).toString().padStart(2, "0") +'-' + dateDocOrig.getDate().toString().padStart(2, "0");
							var dateDocFormatedV9= (dateDocOrig.getMonth()+1).toString().padStart(2, "0")  +'/' + dateDocOrig.getDate().toString().padStart(2, "0") + '/' + dateDocOrig.getFullYear();
							
							//39;546;2023-07-18;39 BOLETA ELECT;;;07/18/2023
							infoFCOriginalNC =  resultContinuar.split(';')[2].substring(0,2)+";"+resultContinuar.split(';')[1]+";"+dateDocFormated+";"+resultContinuar.split(';')[2]+";"+";"+";"+dateDocFormatedV9; 
							Comment1 = "REF:" + resultContinuar.split(';')[2] + ";"+resultContinuar.split(';')[1] + ";;;" + dateDocFormatedV9;
							deferredIDO.resolve(infoFCOriginalNC);
						}
						else
						{
							deferredIDO.reject("No");
						}
					});
				}
				
				
			}
			else
			{
					SearchInfoOriginalDocument(scope,$q, scope.document.ref_sale_sid)
				.then(function(dataReturn){
					//Comment1 ="REF:" + dataReturn.split(String.fromCharCode(165))[3] + ";"+dataReturn.split(String.fromCharCode(165))[1] + ";" + dataReturn.split(String.fromCharCode(165))[5] + ";" + dataReturn.split(String.fromCharCode(165))[4] + ";" + dataReturn.split(String.fromCharCode(165))[6];
					//Comment1 ="REF:39 BOLETA ELECT;1028;1;001;16/02/2023
					Comment1 ="REF:" + dataReturn.split(';')[3] + ";"+dataReturn.split(';')[1] + ";" + dataReturn.split(';')[5] + ";" + dataReturn.split(';')[4] + ";" + dataReturn.split(';')[6];
					deferredIDO.resolve(dataReturn); //"39;1028;16-02-2023;39 BOLETA ELECT;001;1;16/02/2023"
						

				})
				.catch(function(err){
					deferredIDO.reject(err);
					
					
				});
			}
			
			
		}
		else
			deferredIDO.resolve("");
		
		return promiseIDO;
	}

	function updateDocFacturando(sid){
		var reqValidateRest = {
			url: "/api-tekappy/Api.php?url=updateDocFacturandoJS",
			method: "POST",
			dataType: "json",
			contentType: 'application/json',
			params: {
				"sid": sid,
			},
			headers: {
				"accept": "application/json; charset=utf-8;"
			}
		};
		
		$http(reqValidateRest);

	}
		
	
	//alert('Tipo Documento: ' + scope.document.pos_flag1);
	//Toast.Success('Facturación Electrónica', scope.document.pos_flag1 + ' generada exitosamente: ');
	//Toast.Error('Facturación Electrónica','No se pudo actualizar el documento en PRISM con la información Fiscal.');

	function numeroALetras(num) {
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

	async function obtenerFolioDocRef(sid){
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

	var datos_ref = "";
	var folio = "";
	var fecha_ref = "";
	var posflag_num = "";
	var posflag_nombre = "";

	var continuar_fact = true;
	var tipo_ref = "";
	var doc_ref = "";
	var fechaSession_ref = "";
	var pos_ref = "";
	/*
	if(DocType == '1' || DocType == '2'|| DocType == '3'|| DocType == '4' ){
		if(!scope.document.bt_info1){
			Toast.Error("Error", "No se encontro el RUC del usuario");
			deferred.reject();
			continuar_fact = false;
		}
	}*/

	ModelService.get('Document', { sid: scope.document.sid })
			.then(async function(invoiceDoc){
				console.log("se encontro el sid del documento");	
				scope.document = invoiceDoc[0];
				if(scope.document.tracking_number != null && scope.document.tracking_number != "" && scope.document.tracking_number != undefined){
					setTimeout(function () { waitingDialog.hide(); }, 0);
					console.log("Este sid tiene el tracking_no = "+scope.document.tracking_number);
					updateDocFacturando(scope.document.sid);
					Toast.Warning('Documento.', 'Status: Reimprimiendo, Mensaje: Este documento ya tiene el DTE '+scope.document.tracking_number+' generado por lo que se enviara a reimprimir');
					deferred.resolve();
					
				}else{
					var reqValidateRest = {
						url: "/api-tekappy/Api.php?url=getDocFacturando",
						method: "POST",
						dataType: "json",
						contentType: 'application/json',
						params: {
							"sid": scope.document.sid,
						},
						headers: {
							"accept": "application/json; charset=utf-8;"
						}
					};
					
					var respuesta = await $http(reqValidateRest);

					var pasoValidación = false;
					if (respuesta.status == 200) {
						var dataResponsec = angular.fromJson(respuesta.data);
						var mensaje = dataResponsec.msg;
						var respStatus = dataResponsec.status;
						console.log("voy a validar")
						console.log(respStatus);
						if(respStatus == "ok"){
							if(mensaje == "ok"){
								setTimeout(function () { waitingDialog.hide(); }, 0);
								updateDocFacturando(scope.document.sid);
								Toast.Warning('Documento.', 'Status: Reimprimiendo, Mensaje: Este documento ya tiene el DTE generado por lo que se enviara a reimprimir');
								deferred.resolve();
							}else{
								pasoValidación = true;
							}
							
						}else{
							setTimeout(function () { waitingDialog.hide(); }, 0);
							Toast.Error('Error consultando validación del documento.', mensaje);	
							deferred.reject();		
						}


					}else{
						var dataResponsec = angular.fromJson(respuesta.data);
						var mensaje = dataResponsec.msg;
						setTimeout(function () { waitingDialog.hide(); }, 0);
						Toast.Error('Error consultando validación del documento.', 'Mensaje: ' + mensaje);
					}

					if(pasoValidación){
						if(scope.document.pos_flag1.substring(0,2) == '07'){
							if(scope.document.ref_sale_sid){
								datos_ref = await obtenerFolioDocRef(scope.document.ref_sale_sid);
								folio = datos_ref.folio;
								fecha_ref = datos_ref.fecha;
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
									continuar_fact = false;
								}
							}

						}

						if(continuar_fact){
							// VERSION DEL WEBCLIENT
							var version_wc = 4.1;
							//
							try{	
								var reqValidate = {
									url: "/api-tekappy/Api.php?url=getFacturaSovos",
									method: "POST",
									dataType: "json",
									params: {"sid": scope.document.sid,
											"posflag": scope.document.pos_flag1,
											"dni": scope.document.bt_info1,
											"info2": scope.document.bt_info2,
											"cust_name": scope.document.bt_first_name,
											"cust_lastname": scope.document.bt_last_name,
											"cust_dir": scope.document.bt_address_line1,
											"monto_net": (scope.document.transaction_total_amt - scope.document.transaction_total_tax_amt).toFixed(2),
											"tax_amt": scope.document.transaction_total_tax_amt,
											"monto_total": scope.document.transaction_total_amt, 
											"monto_total_letras": numeroALetras(Math.abs(scope.document.transaction_total_amt)),
											"store_name": scope.document.store_name,
											"store_zip": scope.document.store_address_zip,
											"emp_name": scope.document.employee1_full_name,
											"folio": folio,
											"fecha_ref": fecha_ref,
											"posflag_num": posflag_num,
											"posflag_nombre": posflag_nombre,
											"contingencia": !blnNotificar,
											"version_wc": version_wc
										},
									headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
								};

							} catch (error) {
								console.error("❌ Error antes de reqValidate:", error);
							}
							
							waitingDialog.show('Iniciando Proceso de Notificaci\u00F3n de  Documento Electr\u00F3nico');
							await $http(reqValidate).then(function(response){
								setTimeout(function () { waitingDialog.hide(); }, 0);
								updateDocFacturando(scope.document.sid);
								if(response.data.estado == "error"){
									Toast.Error("Error", response.data.msg);
									deferred.reject();
								}else{
									if (tipo_ref && doc_ref && fechaSession_ref && pos_ref) {
										sessionStorage.removeItem("tipo_ref");
										sessionStorage.removeItem("doc_ref");
										sessionStorage.removeItem("fecha_ref");
										sessionStorage.removeItem("pos_ref");

									}


									Toast.Success('Generada y Firmada Exitosamente. Numero de Folio: ' + response.data.folio)
									deferred.resolve();
								}
								
							})
						}

					}
				}
			},function(){
				setTimeout(function () { waitingDialog.hide(); }, 0);
				deferred.reject('Error actualizando la informaci\u00F3n del documento');
			});;
				

	
	
	//deferred.resolve();
	/*
	if(sessionStorage.getItem("fact_man") == "true"){
		deferred.resolve();
	}
	else if (
			(scope.document.transaction_total_amt > 0 && ['1','6','201','206','901','906'].includes(DocType)) ||
			(scope.document.transaction_total_amt < 0 && ['3','8','203','208','903','908'].includes(DocType))
			)
		{
			console.log("SID : ");
			console.log(scope.document.sid);
			console.log(scope.document);
			console.log("DocType");
			console.log(DocType);
			console.log(proceso);
			
			var url_FacturaAFIP= "getFacturaAFIP";
			
			if(['901','903','906','908'].includes(DocType)){
				var url_FacturaAFIP= "getFacturaAFIP_CAEA";
			}	

			var refRpro9 = "";
			if(["3", "8", "203", "208", "903", "908"].includes(DocType)){
				refRpro9 = sessionStorage.getItem("sid_doc_rpro9");
				
			}


			var reqValidate = {
				url: "/api-tekappy/Api.php?url="+url_FacturaAFIP,
				method: "POST",
				dataType: "json",
				params: {"sid": scope.document.sid,
						"sid_rpro9": refRpro9
				 },
				headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
			};
			waitingDialog.show('Iniciando Proceso de Notificaci\u00F3n de  Documento Electr\u00F3nico');
			
			$http(reqValidate).then(function(response){
				try{

					try{
						sessionStorage.removeItem("sid_doc_rpro9");
					}catch(err){
						console.log(err);
					}

					var mensaje = "";
					console.log(response.data);
					if( response.data.estado == "error" || response.data.msg != "" ){
						mensaje += response.data.msg;
					}

					if(mensaje != ""){
						console.log("mensaje no es vacio",mensaje);
						Toast.Error(mensaje);
						setTimeout(function () { waitingDialog.hide(); }, 0);
						if( response.data.estado == "error"){
							deferred.reject();
						}else{
							deferred.resolve();
						}		
					}else{
						console.log(response.data.estado);
						if( response.data.estado == "ok"){
							var cae = 	response.data.cae;
							var folio = 	response.data.folio;
							console.log(cae);
							console.log(folio);
							
							Toast.Success(proceso +' Generada y Firmada Exitosamente. Numero de Folio: ' + folio);
							setTimeout(function () { waitingDialog.hide(); }, 0);
							deferred.resolve();
						}else{
							Toast.Error("No se pudo obtener el CAE, por favor intente nuevamente");
							setTimeout(function () { waitingDialog.hide(); }, 0);
							deferred.reject();
									
						}	
					}
				}catch(err){
					console.log(err);
					var error = err + "";
					var mensaje = "Falta configuración de datos fiscales para la impresión , por favor contacte a soporte";
					setTimeout(function () { waitingDialog.hide(); }, 0);
					Toast.Error(mensaje);
					deferred.reject();
				}

				
			})
			
			
		}
	else
	{
		Toast.Error('Validación','El total del documento y el tipo de Documento no coincide, vuelva a la pantalla anterior y seleccione el tipo de documento correcto.');
		deferred.reject();
	}
	*/
	
  	return deferred.promise;
	
  }

);