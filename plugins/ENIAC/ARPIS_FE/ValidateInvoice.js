ButtonHooksManager.addHandler(['before_posTransactionTenderTransaction','before_posTransactionCash', 'before_posTransactionCreditCard','before_posTransactionCentralGiftCard','before_posTransactionGiftCertificate'],
  function($q,$log, ModelService,$http, Toast,PosFlagControlMain,DocumentPersistedData,NotificationService,ModalSolicitudCoordenadasService,alertService) {
		var deferred = $q.defer();
		var custID = DocumentPersistedData.BillToCustomerData.ID;
		var documentSid = DocumentPersistedData.DocumentInformation.Sid;

		async function checkTipoId(dataDoc){
			
			var flagsA = ["001", "003", "201", "203", "901", "903"]; // Tipos de documento de tipo A
			var flagsB = ["006", "008", "206", "208", "906", "908"];

			return true
			
			/*
			if(!custID && (flagsA.includes(dataDoc.pos_flag1.substring(0, 3)))){
				Toast.Error('Validacion','Tipo de documento debe contar con un cliente con ID de tipo CUIT');
				return false;
			}else{
				if(custID){
					var reqUploadSettings = {
						url: "/api-arpis/Api.php?url=getPercepcionCliente",
						method: "POST",
						dataType: "json",
						contentType: 'application/json',
						params: {
							"sid": DocumentPersistedData.BillToCustomerData.Sid,
						},
						headers: {
								"accept": "application/json; charset=utf-8;"
							}
					}; 
					var respuesta = await $http(reqUploadSettings);
					var jsonResponse = angular.fromJson(respuesta.data);
					var tipoDeDocumento = jsonResponse.data[0].INFO2;
					if(tipoDeDocumento != 80 && (flagsA.includes(dataDoc.pos_flag1.substring(0, 3)))){
						Toast.Error('Validacion','Tipo de documento debe contar con un cliente con ID de tipo CUIT');
						return false;
					}else if(tipoDeDocumento == 80 && (flagsB.includes(dataDoc.pos_flag1.substring(0, 3)))){
						Toast.Error('Validacion','Los clientes identificados con CUIT solo pueden generar documentos de tipo A');
						return false;
					}
					else{
						return true;
					}
				}else{
					return true;
				}
				
			}*/
			


		} 

        ModelService.get('Document',{sid:documentSid,cols:'*,item.*,coupon.*,discount.*,item.discount.*'}).then(async function(data){
            var thisDocument= data[0]
            console.log("Pos transaction ");
			
			var tipo=99;
			var distinto= false;
            for(let item of thisDocument.items){
                console.log(item.item_type);
				if (tipo==99){
					tipo=item.item_type;
				}else if(tipo!=item.item_type){
					distinto=true;
				}
            }
			
			if(distinto){
				 Toast.Error('Validacion','Solo puede realizar un tipo de transacción Venta/Devolución');
                 deferred.reject(); 
			} else {
				// Continuar con las validaciones adicionales
				
				
				console.log('Revisando la cantidad de Lineas del Documento SID:' + DocumentPersistedData.DocumentInformation.Sid); 
				PosFlagControlMain.CheckIfDocHaveMaxItem(DocumentPersistedData.DocumentInformation.Sid,'').then(function(resultado){
					if (resultado==false)
					{
						PosFlagControlMain.ReturnDocInfo(DocumentPersistedData.DocumentInformation.Sid).then(function(dataDoc){
							console.log("linea 19",dataDoc);

							var reqSettings = {
								url: "/api-arpis/Api.php?url=getConfiguracion",
								method: "POST",
								dataType: "json",
								contentType: 'application/json',
								params: {
									"opc": "MONTO_MAXIMO_SINCLIENTE",
								},
								headers: {
									"accept": "application/json; charset=utf-8;",
									"Access-Control-Allow-Origin": "*"
								}
							};
							$http(reqSettings).then(async function (response) {
								var respuesta = response.data[0].ACTIVO;
						
								if(respuesta == 1){
									console.log(response.data[0].VALOR);
									if(custID != ""){
										var customer = await ModelService.get('Customer',{filter: 'sid,eq,' + DocumentPersistedData.BillToCustomerData.Sid + '',cols:'*'});
										if(customer[0].info1 == "20551938353"){
											Toast.Error('Validación','No se pueden realizar pagos con el RUC de Samsonite');
											deferred.reject(); 
										}
									}

									if(dataDoc.transaction_total_amt > 0 && dataDoc.pos_flag1 == '01 Fact Tax Free'){
										if(custID ==""){
											Toast.Error('Validación','Factura Tax Free requiere de un cliente con Pasaporte, DI extranjero o Salvoconducto');
											deferred.reject(); 
										}else{
											var customer = await ModelService.get('Customer',{filter: 'sid,eq,' + DocumentPersistedData.BillToCustomerData.Sid + '',cols:'*'})
											if(customer[0].info2 != "4" && customer[0].info2 != "7" && customer[0].info2 != "90"){
												Toast.Error('Validación','Factura Tax Free requiere de un cliente con Pasaporte, DI extranjero o Salvoconducto');
												deferred.reject(); 
											}else{
												deferred.resolve();
											}
										}
									}else if (dataDoc.transaction_total_amt > 0 && dataDoc.pos_flag1 == '01 Fact Título Grat.'){

										var coordenadas = function(deferred){
											console.log("coordenadas 3");
											var arrLetras = ['A','B','C','D','E','F','G','H','I','J'];
											var arrNum = ['1','2','3','4','5'];
											letra1 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
											numero1 = arrNum[Math.floor(Math.random() * arrNum.length)];
											letra2 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
											numero2 = arrNum[Math.floor(Math.random() * arrNum.length)];
											letra3 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
											numero3 = arrNum[Math.floor(Math.random() * arrNum.length)];
											
											var modalOptions =  {
													closeButtonText: 'Cancelar',
													headerText: 'Coordenadas',
													actionButtonText: 'Continuar',
													bodyText1: 'Favor ingresar coordenadas de autorización',
													C1: letra1+numero1,
													C2: letra2+numero2,
													C3: letra3+numero3
													};
											setTimeout(	function () { waitingDialog.hide(); }, 0);
											ModalSolicitudCoordenadasService.showModal({}, modalOptions).then
											(function (result) 
											{ 
												if(result == 'Error'){
												var modalOptions = {
													closeButtonText: 'Cerrar',
													headerText: 'Error',
													bodyText1: 'Las coordenadas ingresadas no son validas.',
													bodyText2: ''
													};
													$(".modal").remove();
													$(".modal-backdrop").remove();
													setTimeout(function () { waitingDialog.hide(); }, 0);
													alertService.showModal({}, modalOptions)
													.then(function (result) {
														deferred.reject();
													});
												
												}else{	
												if(result == 'No'){
													deferred.reject();
												}else{
													var reqUploadSettings = {
														url: "/api-arpis/Api.php?url=getCoordenadas",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"json": result,
															"tienda": dataDoc.store_number,
															"opcion": "ACTIVAR_TITULO_GRAT",
														},
														headers: {
															"accept": "application/json; charset=utf-8;"
														}
													}; 
													$http(reqUploadSettings).then(function (responseUpload) {
													var respuesta = responseUpload.data;
													console.log(respuesta) ;
													if (respuesta.estado == "error") {
														var modalOptions555 = {
														closeButtonText: 'Cerrar',
														headerText: 'Error',
														bodyText1: 'Error: '+respuesta.msg,
														bodyText2: ''
														};
														setTimeout(function () { waitingDialog.hide(); }, 0);
														alertService.showModal({}, modalOptions555)
														.then(function (result) {
															deferred.reject();
														});
													}else{
														if(respuesta[0].ESTADO == "0"){
														var modalOptions555 = {
															closeButtonText: 'Cerrar',
															headerText: 'Error',
															bodyText1: 'Las coordenadas ingresadas no son validas',
															bodyText2: ''
														};
														setTimeout(function () { waitingDialog.hide(); }, 0);
														alertService.showModal({}, modalOptions555)
															.then(function (result) {
															deferred.reject();
															});
														}else{
															console.log("estamos OK");
															deferred.resolve()
														}			
													}											
													}, function (error) {		
													var modalOptions555 = {
														closeButtonText: 'Cerrar',
														headerText: 'Error',
														bodyText1: 'Error: No fue posible conectarse con servidor de validaciones',
														bodyText2: ''
													};
													setTimeout(function () { waitingDialog.hide(); }, 0);
													alertService.showModal({}, modalOptions555)
														.then(function (result) {
														deferred.reject();
														});
													
													});
													
												}	
												}
											}
											);
										}
										coordenadas(deferred);
									}
									
									else if(custID =="" && dataDoc.transaction_total_amt > parseInt(response.data[0].VALOR, 10) && dataDoc.transaction_total_amt > 0)
									{
										/*
										console.log('Documento sin Cliente');
										deferred.resolve();*/								
										Toast.Error('Validación','Debe seleccionar un Cliente para este tipo de Documento.');
										deferred.reject(); 
										
									}else if((dataDoc.transaction_total_amt > 0 && dataDoc.pos_flag1 == '01 Factura Elect.' || dataDoc.transaction_total_amt > 0 && dataDoc.pos_flag1 == '01 Fact 01 Factura de Cont.') && custID ==""){
										Toast.Error('Validación','Debe seleccionar un Cliente para este tipo de Documento.');
										deferred.reject(); 
										
									}
									else
									{
										var flagsMiPYME = ["201", "203", "206", "208"];	
										if ((dataDoc.transaction_total_amt>=0) &&(dataDoc.receipt_type==0)){
											var validacionId = await checkTipoId(dataDoc);
											if(validacionId){
												/*Aqui se aplican las validaciones para los documentos MiPYME*/
												console.log("estoy en la parte de validacion de MiPYME BLOQUE VENTA");
												if (flagsMiPYME.includes(dataDoc.pos_flag1.substring(0, 2))){
													console.log("es un documento MiPYME");
													
													var reqSettings = {
														url: "/api-arpis/Api.php?url=getConfiguracion",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"opc": "MONTO_MINIMO_MIPYME",
														},
														headers: {
															"accept": "application/json; charset=utf-8;",
															"Access-Control-Allow-Origin": "*"
														}
													};
													$http(reqSettings).then(async function (response) {
														var respuesta = response.data[0].ACTIVO;
												
														if(respuesta == 1){
															console.log(response.data[0].VALOR);
															if(dataDoc.transaction_total_amt < parseInt(response.data[0].VALOR, 10) && dataDoc.transaction_total_amt > 0)
															{				
																console.log("no cumple monto minimo");
																const valor = parseFloat(response.data[0].VALOR) || 0;
																const valorFormateado = valor.toLocaleString('es-AR', { minimumFractionDigits: 0 });	
																Toast.Error('Validación','El monto minimo para operaciones MiPYME es de $'+valorFormateado);
																deferred.reject(); 		
															}else{
																console.log("todo OK");
																deferred.resolve();
															}	
														}else{
															Toast.Error('Validación','No se encontro monto minimo para operaciones MiPYME.'); 
															deferred.reject(); 	
														}
													});	
												}else{	
													deferred.resolve();
												}
											}else{
												deferred.reject();
											}
		
										}else if ((dataDoc.transaction_total_amt<0) &&(dataDoc.receipt_type==1) && (dataDoc.pos_flag1.substring(0, 2)=='07')){
											if(custID ==""){
												Toast.Error('Validación','Debe seleccionar un Cliente para este tipo de Documento.'); 
												deferred.reject(); 
											}else{	
												var validacionId = await checkTipoId(dataDoc);
												console.log("pase la validacion ",validacionId);
												if(validacionId){
													/*Aqui se aplican las validaciones para los documentos MiPYME*/
													console.log("estoy en la parte de validacion de MiPYME BLOQUE DEVOLUCION")
													if (flagsMiPYME.includes(dataDoc.pos_flag1.substring(0, 2))){
														console.log("es un documento MiPYME");
														deferred.resolve();
													}else{	
														deferred.resolve();
													}	
												}else{
													deferred.reject();
												}
											}
										}else{
											console.log('Total del Documento y Tipo de Documento no es compatible. Total: $' + dataDoc.transaction_total_amt + ', Tipo Venta:' + dataDoc.receipt_type+", tipo documento:" + dataDoc.pos_flag1.substring(0, 2)); 
											Toast.Error('Validacion','El total del documento y el Tipo de Documento no coincide');
											deferred.reject(); 
										}	
									}	
								}else{
									Toast.Error('Validación','No se encontro monto base.'); 
									deferred.reject(); 	
								}
							});

							
						
						}).catch(function(err){
							console.log(err); 
							Toast.Error('Error','Error:' + err);
							deferred.reject();
						});
					}
					else
					{
						console.log('Maximo numero de lineas'); 
						Toast.Error('Validacion','Se ha exedido el máximo numero de líneas en el documento Max Bol:'+ sessionStorage.getItem("PFCONTROL_MAXLINEBOL") + ', Max Fac/NC:' +sessionStorage.getItem("PFCONTROL_MAXLINEOT")+ '. Elimine las que estan de más para poder procesar.');
						deferred.reject(); 
					}
				}).catch(function(err){
					console.log(err); 
					Toast.Error('Error','Error:' + err);
					deferred.reject();
				});
			}
        });	
		return deferred.promise;	
  }
);
