//***V.1.0***

let ref_auth;
var API = {

    myvoidTransaction: function (typeProcess, $http, DocumentPersistedData, $translate, NotificationService, ResourceNotificationService, deferred, tender, scope, $state, ModelService, Transaction, numeroOperacion) {
        scope.reenvio = false;
		var payload = {
            "eftdata0": tender.eftdata0,
            "strTransactionSID": DocumentPersistedData.DocumentInformation.Sid,
            "tender_type": tender.tender_type,
            "operationNumber": numeroOperacion
        };
        NotificationService.ajaxLoader($translate.instant('TDC'), $translate.instant('P-TR'));
        $http.post('/v1/rest/calltransbankrefund', payload).then(function (data) {
            try {
                var payment = angular.fromJson(data.data);
                $(".modal").remove();
                $(".modal-backdrop").remove();

                if (!payment.code && !payment.ErrorCode && payment.OverallResult !== 'Failure' && data.status !== 501) {
                    if (payment.invc_sid == DocumentPersistedData.DocumentInformation.Sid) {
                        if (payment.authorization_code != "") {
                            if (typeProcess == 'give') {
                                console.log(new Date().getHours() + ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - servicio que reversa el pago ejecutado exitosamente");

                                deferred.resolve();

                            } else {
                                if (typeProcess == 'refund') {
                                    console.log(new Date().getHours() + ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - servicio que reversa el pago ejecutado exitosamente");
                                    deferred.resolve();
                                } else {

                                    ResourceNotificationService.showError($translate.instant('Validación'), "Operacion invalida");
                                    deferred.reject();
                                }
                            }
                        } else {
                            ResourceNotificationService.showError($translate.instant('Validación'), "No se pudo confirmar el reverso" + payment.strMessage);
                            deferred.reject();
                        }
                    }
                } else {
                    console.log(payment.errormsg);
                    if (payment.code || data.strMessage) { // if there is actual error text, show that otherwise show generic error
                        ResourceNotificationService.showError($translate.instant('Validación'), payment.strMessage);
                    } else {
                        ResourceNotificationService.showError($translate.instant('Validación'), $translate.instant('5283'));
                    }
                    deferred.reject();
                }
            } catch (err) {
                $(".modal").remove();
                $(".modal-backdrop").remove();
                ResourceNotificationService.showError($translate.instant('Validación'), 'Un error ha ocurrido en el proceso de reverso del pago:' + err.message);
                deferred.reject();
            }
        }, function (error) {
            $(".modal").remove();
            $(".modal-backdrop").remove();
            deferred.reject();
        });
        return deferred.promise;
    }

}

prismApp.controller("TBrefundTenderCtrl", ["$scope", "$window", "$q", "ExternalDataService", "ppTransbankPaymentService", "Toast", "ModelService", "$http", "DocumentPersistedData", "ExternalDataService", "$state" , "NotificationService", "prismSessionInfo" , function ($scope, $window, $q, ExternalDataService, ppTransbankPaymentService, Toast, ModelService, $http, DocumentPersistedData, ExternalDataService, $state, NotificationService, prismSessionInfo) {
    var deferred = $q.defer();

    // Se deja tipo de pago "Tarjetas Bancarias" como predeterminado en la selección
    /*$scope.$watch('activeTenderType', function(newVal) {
        if (newVal === 2) {
            // Cuando tenderType == 2 (Otros medios de pago), se setea Tarjetas por defecto
            var tarjetas = $scope.creditCardTypes.find(function(cctype) {
                return cctype.name === 'Tarjetas';  // Assuming 'Tarjetas' is the name
            });

            if (tarjetas) {
                $scope.tender.creditType = tarjetas.sid;
            }
        }
    });
	*/

	//Se resetean valores por defecto en inputs de tipos de pago
	$scope.$watch('tender.creditType', function(newVal) {
		if (newVal) {
			$scope.tender.creditAuth = '';
			$scope.tender.tipoProcesamientoCr = '';
		}
	});

    $scope.onInitTBRefund = function () {

        var deferred = $q.defer();
        if (ExternalDataService.scope.tender.mode == 'Give' && ExternalDataService.scope.tender.tenderType == 'CreditCard') {
            ppTransbankPaymentService.GetRefundTenders(ExternalDataService.scope.document.sid).then(function (data) {
                if (data.length > 0) {
                    //filtro la data de las que ya fueron anuladas
                    myArray = data.filter(ar => !$scope.givenTenders.find(rm => (rm.card_type_name == ar.card_type_name && (rm.amount * -1) == ar.amount)));
                    $scope.tbrfTenders = myArray;

                } else {
                    Toast.Warning('2920', 'No hay pagos registrados con este medio.');
                }
            });
        }
        return deferred.promise;
    };

	$scope.isManualBilling = false;
    $scope.manualBillingInput = "";

	$scope.removeDebito = function(){
		console.log("Tenders disponibles:");
		console.log($scope.availableTenders);
		$scope.availableTenders = $scope.availableTenders.filter(function (tender) {
			return tender.name !== 'DebitCard';
		  });
		console.log($scope.availableTenders);
	}

    // Función para validar el formato del input
    $scope.isInputValid = function() {
        if (!$scope.isManualBilling) {
            return true; // Si el input no está activado, desactiva el botón
        }
        const regex = /^[A-Za-z]+-\d+$/; // Patrón: Letras seguidas de un guión y un número
        return regex.test($scope.manualBillingInput);
    };

	$scope.checkFactMan = function(){
		if(sessionStorage.getItem("fact_man") == "true"){
			$scope.isManualBilling = true;
		}else{
			$scope.isManualBilling = false;
		}
	}

	$scope.isDisabledButton02 = true; 
	$scope.isDisabledButton03 = true; 
	$scope.isDisabledButton04 = true;

	$scope.checkPercepciones = async function(){
		console.log("Percepciones");
		console.log($scope);
		console.log(ExternalDataService.scope);
		console.log(ExternalDataService.scope.customer.sid);

		var reqUploadSettings = {
			url: "/api-arpis/Api.php?url=getPercepcionCliente",
			method: "POST",
			dataType: "json",
			contentType: 'application/json',
			params: {
				"sid": ExternalDataService.scope.customer.sid,
			},
		headers: {
				"accept": "application/json; charset=utf-8;"
			}
		}; 

		await $http(reqUploadSettings).then(function (response){
			var jsonResponse = angular.fromJson(response.data);
			var aplicaPercepcion = jsonResponse.data[0].ALTERNATE_ID1;
			console.log(aplicaPercepcion);

			if(aplicaPercepcion == 'S'){
				var montoTotal = ExternalDataService.scope.document.transaction_total_amt;
				var montoTax = ExternalDataService.scope.document.transaction_tax1_amt;
				var montoBase = (montoTotal - montoTax);

				//TODO porcentaje desde BBDD
				var porc = 0.15;
				var montoConPercepcion = Math.round((montoTotal + (montoBase * porc)) * 100) / 100;
				console.log(montoConPercepcion);
			}
		})
	}
}]);

var WEBCLIENT_VERSION = 'version=2.3';

ButtonHooksManager.addHandler(['before_posTenderTake', 'before_posTenderGive'],
    function ($q, $uibModal, $resource, DocumentPersistedData, PrismUtilities, NotificationService, Templates, ModelService, prismSessionInfo, CreditCardTypes, $timeout, $http, TenderTypes, PrintersService, ShopperDisplay, $state, $translate, ExternalDataService, Transaction, HookEvent, $rootScope, ResourceNotificationService, Toast, ppTransbankPaymentService,ModalSolicitudCoordenadasService,alertService,MetodoPagoService, modalService, InvcSidService) {
        var deferred = $q.defer();
		/*
		function logActualizaVersionWebClient($http, accion, local, remote) {
			try {
				$http({
					url: "/api-tekappy/Api.php?url=getLogActualizaVersionWebClient",
					method: "POST",
					params: {
						accion: accion,
						local: local,
						remote: remote
					},
					headers: {
						accept: "application/json; charset=utf-8"
					}
				});
			} catch (e) {
				// No hacer nada, no debe romper el flujo
			}
		}
		function mostrarModalActualizandoCache($q, $timeout, NotificationService, modalService) {
			var deferred = $q.defer();

			var modalOptions = {
				headerText: "Cambio de versión",
				bodyText: "Se detecto nueva versión del sistema, por favor presionar el boton 'Continuar' para realizar la actualización y vuelva a intentar con el pago",
				actionButtonText: "Continuar",
				closeButtonText: ">>>>"
			};

			modalService.showModal({}, modalOptions).then(function (confirm) {

				if (confirm !== "Si") {
					deferred.reject();
					return;
				}

				NotificationService.ajaxLoader("Actualización", "Actualizando caché...");

				if ("caches" in window) {
					caches.keys().then(function (names) {
						names.forEach(function (name) {
							caches.delete(name);
						});
						$timeout(function () {
							window.location.reload(true);
						}, 300);
					});
				} else {
					$timeout(function () {
						window.location.reload(true);
					}, 300);
				}

				deferred.resolve(true);
			});

			return deferred.promise;
		}
		function shouldLogVersionChange(remoteVersion) {
			try {
				var lastLoggedVersion = localStorage.getItem('WEBCLIENT_LAST_LOGGED_VERSION');

				if (lastLoggedVersion !== remoteVersion) {
					localStorage.setItem('WEBCLIENT_LAST_LOGGED_VERSION', remoteVersion);
					return true;
				}
			} catch (e) {
				// Si falla localStorage, igual permitimos log
				return true;
			}

			return false;
		}

		function checkWebClientVersionAndRefreshIfNeeded(
			$http,
			$q,
			$timeout,
			NotificationService,
			modalService
		) {
			var deferred = $q.defer();

			$http.get('/WebClient/version/version.txt', { cache: false })
				.then(function (response) {

					if (!response || !response.data) {
						deferred.resolve(false);
						return;
					}

					var remoteVersion = String(response.data).trim();

					// Log consola (estilo proyecto)
					console.log(
						new Date().getHours() + ':' +
						new Date().getMinutes() + ':' +
						new Date().getSeconds() +
						' - WebClient version check | Local: ' +
						WEBCLIENT_VERSION +
						' | Remote: ' +
						remoteVersion
					);

					// =======================
					// SOLO SI CAMBIA VERSION
					// =======================
					if (remoteVersion !== WEBCLIENT_VERSION) {

						// Log SOLO UNA VEZ POR VERSION
						if (shouldLogVersionChange(remoteVersion)) {
							logActualizaVersionWebClient(
								$http,
								'UPDATE_DETECTED',
								WEBCLIENT_VERSION,
								remoteVersion
							);
						}

						mostrarModalActualizandoCache(
							$q,
							$timeout,
							NotificationService,
							modalService
						).then(function (didRefresh) {
							deferred.resolve(!!didRefresh);
						});

						return;
					}

					deferred.resolve(false);
				})
				.catch(function () {
					deferred.resolve(false);
				});

			return deferred.promise;
		}*/

		
			console.log("Reenvio = false");
			$rootScope.reenvio = false;
			//Obtiene info de la sesion actual
			$rootScope.sessionInfo;

			console.log(ModelService);

			$http({ method: 'GET', url: '/v1/rest/session' }).then(function(response){
				const responseSession = response.data;
				$rootScope.sessionInfo = responseSession[0];
				console.log("rootScope: ", $rootScope.sessionInfo)      
			})
			
			console.log("posTenderGive 1");

			
			var TenderInfo = ExternalDataService.scope.tender;
			$rootScope.hookEvent = HookEvent;
			//to access the button access the target property of HookEvent
			var activatingButton = $rootScope.hookEvent.target;
			
			var document = [], // To store document information
				tender = [{ // To store Tender information
					amount: DocumentPersistedData.DocumentInformation.Tenders.CurrentAmt, // Tender amount from tender screen
					mode: DocumentPersistedData.DocumentInformation.Tenders.CurrentMode, // Tender Mode (take/give)
					type: DocumentPersistedData.DocumentInformation.Tenders.CurrentType, // Tender type (as integer)
					authcode: DocumentPersistedData.DocumentInformation.Tenders.AuthCode, //Tender Auth code
				}],
				sessionInfo = prismSessionInfo.get(), // Configuring settings and calls to server module
				documentParams = {
					sid: DocumentPersistedData.DocumentInformation.Sid,
					cols: '*'
				},
				scope = ExternalDataService.scope;
		
			
		
			var continuar;


			
			console.log(scope.document.pos_flag1.substring(0,2));

			var checkbox = angular.element('#chec');
			var isChecked = checkbox.prop('checked');
			var factManual = "";
			console.log(isChecked);

			if(scope.document.pos_flag1.substring(0,2) == "00" && isChecked){
				factManual = angular.element('#factMan')[0].value;

				const regex = /^[A-Za-z]+-\d+$/; // Patrón: Letras seguidas de un guión y un número
				if(regex.test(factManual)){

					var reqSettings = {
						url: "/api-arpis/Api.php?url=guardarFactMan",
						method: "POST",
						dataType: "json",
						contentType: 'application/json',
						params: {
							"sid": DocumentPersistedData.DocumentInformation.Sid,
							"valor": factManual,
						},
						headers: {
							"accept": "application/json; charset=utf-8;",
							"Access-Control-Allow-Origin": "*"
						}
					};
					$http(reqSettings).then(function (response) {console.log(response)});

				}else{
					NotificationService.addAlert('Formato de factura manual invalido', 'Validación').then(function () {
						// exit the plugin and cancel tender process
						deferred.reject();
						return;
					});

					deferred.reject();
					return deferred.promise;
				}
				console.log(factManual);
			}
			

			//No permite tomar cuando el monto ya esta pagado por completo
			if(tender[0].type == 0){

				if(tender[0].amount == 0){
					NotificationService.addAlert('Total de la venta ya esta pagada', 'Validación').then(function () {
						// exit the plugin and cancel tender process
						deferred.reject();
						return;
					});

					deferred.reject();
					return deferred.promise;
				}
			}
			
			
		
				/*
			ModelService.get('Document',documentParams).then(function (data) {
				console.log("Nombre del tender : ", data[0].tender_name);
				console.log(angular.element('#creditType')[0].value);

			})*/
			var tender_name = scope.tender.tenderType;
			var document_SID = DocumentPersistedData.DocumentInformation.Sid;

			var blnContinue = true;
			if (scope.activeTenderType != tender[0].type) {
				try {
					tender[0].type = scope.activeTenderType;
					var tmpobj = scope.availableTenders.find(selectedTenderobj =>
						scope.activeTenderType == selectedTenderobj.index);
					if (PrismUtilities.isNullOrEmpty(tmpobj)) {
						blnContinue = false;
					} else {
						tender_name = tmpobj.name;
					}
				} catch (err) {
					blnContinue = false;
				}
			}
			console.log("posTenderGive 2");
			//*********************ARPIS COORDENADAS*******************************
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
			
			//*********************************************************************
			console.log("posTenderGive 3");

			function otrosMediosPagoNOTransbank(MetodoPago, TenderInfo) {
				console.log("MetodoPago -->"+MetodoPago);
				console.log("angular.element('#tipoProcesamientoCr')[0].value -->"+angular.element('#tipoProcesamientoCr')[0].value);
				try{
					if(angular.element('#tipoProcesamientoCr')[0].value == "ManualCr"){
						var NroAutorizacion= angular.element('#creditAuth')[0].value;
						var NroTransaccion = angular.element('#card_number')[0].value;
						if (NroAutorizacion != "" &&  NroTransaccion !="")
						{
								var take = (tender[0].mode.toUpperCase() == 'TAKE');
								var path = take ? "payment" : "refund";
								var newTender = ModelService.create('Tender'); // create new tender object
								var currentDate = new Date();
								if (take) {
									newTender.taken = parseFloat(tender[0].amount);
								} else {
									newTender.given = parseFloat(tender[0].amount);
								}
								var strcreditType = angular.element('#creditType')[0].value.split(':')[1];
								newTender.document_sid = DocumentPersistedData.DocumentInformation.Sid; // set tender document sid                   
								newTender.creditAuth = angular.element('#creditAuth')[0].value; // set authorization code based on return authcode 
								newTender.authorization_code = angular.element('#creditAuth')[0].value;
								//newTender.eftdata0 = "1" + "~" + 0 + "~" + angular.element('#customCardNumber')[0].value + "~" + strcreditType + "~" + angular.element('#customCardNumberQuote')[0].value + "~~" + angular.element('#creditAuth')[0].value + "~" + tender[0].amount + "~~~" + currentDate.getDate() + "~" + currentDate.getHours() + currentDate.getMinutes() + currentDate.getSeconds() + "~~" + strcreditType + "~";;
								newTender.eftdata0 = "1" + "~" + 0 + "~0000~" + strcreditType + "~1~~" + angular.element('#creditAuth')[0].value + "~" + tender[0].amount + "~~~" + currentDate.getDate() + "~" + currentDate.getHours() + currentDate.getMinutes() + currentDate.getSeconds() + "~~" + strcreditType + "~";
								
								var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();
								
								newTender.eftdata3 = "Tarjeta de Crédito";
								if(MetodoPago == "YAPE_IZIPAY" || MetodoPago == "PLIN_IZIPAY"){
									newTender.card_type_name = MetodoPago;
									newTender.tender_name = MetodoPago;
								}else{
									newTender.card_type_name = tipoNombreSeleccionado;
									newTender.tender_name = tipoNombreSeleccionado;
								}
								
								newTender.tender_type = 2;
								newTender.eftdata4 = angular.element('#numCuotas').val();
								newTender.eftdata6 = angular.element('#numLote').val();
								newTender.eftdata7 = angular.element('#numCupon').val();
								newTender.creditType = strcreditType;
								newTender.card_number = NroTransaccion;
			
								ModelService.get('Document', documentParams).then(function (data) {
									document = data[0];
									document.addTender(newTender).then(function () { //add the tender to the document
										ModelService.get('Document', documentParams)
											.then(function (data) {
												document = data[0];
												// Reload page to show added tenders
												if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
													scope.updateDocument(true);
												} else {
													$state.go($state.current, {}, {
														reload: true
													})
												}
											}, function (error) {
												NotificationService.addAlert("Cod. 006. " + error, 'Validación');
											});
									}, function (error) {
										NotificationService.addAlert("Cod. 007. " + error, 'Validación');
									});
								}, function (error) {
									NotificationService.addAlert("Cod. 008. " + error, 'Validación');
								});
			
								//lblResultadoTarjeta = "1" + "~" + strTipoVenta + "~" + txtNumeroTarjeta + "~" + cbTipoTarjeta + "~" + txtCantidadCuotas + "~" + txtMontoCuota + "~" + txtNumeroAutorizacion + "~" + txtMonto + "~~~" + strFecha + "~" + strHora + "~~" + cbTipoTarjeta + "~";
						}
						else
						{
							NotificationService.addAlert("Falta completar el Nro de Autorización y/o Código Transacción", 'Validación');
						}
					}else if(MetodoPago == "Mercado Pago Online" || MetodoPago == "Mercado Pago"  || MetodoPago == "Scotia Puntos"  || MetodoPago == "Millas Benefit IBK" 
							|| MetodoPago == "Qore Loyalty BCP" || MetodoPago == "GIFTCARD" || MetodoPago == "Muestras"  || MetodoPago == "Puntos Vida BBVA" || MetodoPago == "PLIN_IZIPAY" 
							|| MetodoPago == "Transferencias Bancarias" || MetodoPago == "Tarjeta Mercado Pago" || MetodoPago == "YAPE_IZIPAY" || MetodoPago == "Devolución Casa Matriz"
							|| MetodoPago == "PowerPay"){
						console.log("otrosMediosPagoNOTransbank");
						
						if(MetodoPago == "Ajuste por retención"){
							var modalOptions = {
								closeButtonText : 'Volver',
								actionButtonText : 'Continuar (coordenadas)',
								bodyText : 'Pago con Ajuste por retención',
								headerText : "Validar"					
							};
						
							modalService.showModal({}, modalOptions).then(function (confirm) {
								if(confirm == "Si"){
									return true;
								}else{
									return false;
								}
							}).then(function(continuar){
								if(continuar){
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
									ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function (result) 
									{ 
										console.log("Resultado de coordenadas");
										console.log(result);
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
											return alertService.showModal({}, modalOptions)
												.then(function (result) {
													seguirDev = false;
												});
										}else{
											if(result == 'No'){
												seguirDev = false;
											}else{
												ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
													var reqUploadSettings = {
														url: "/api-arpis/Api.php?url=getCoordenadas",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"json": result,
															"tienda": data[0].store_number,
															"opcion": "AJUSTERETENCION",
														},
													headers: {
															"accept": "application/json; charset=utf-8;"
														}
													}; 
													$http(reqUploadSettings).then(function (responseUpload) {
														var respuesta = responseUpload.data;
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
																deferred.reject()
															});
														}else{
															if(respuesta[0].ESTADO != "1"){
																var modalOptions555 = {
																closeButtonText: 'Cerrar',
																headerText: 'Error',
																bodyText1: 'Las coordenadas ingresadas no son validas',
																bodyText2: ''
																};
																setTimeout(function () { waitingDialog.hide(); }, 0);
																alertService.showModal({}, modalOptions555)
																.then(function (result) {
																	//deferred.resolve();
																	deferred.reject();
																});
															}else{
																var payload = {
																	"amount": parseFloat(tender[0].amount)
																};
																var take = (tender[0].mode.toUpperCase() == 'TAKE');
																var path = take ? "payment" : "refund";
																var newTender = ModelService.create('Tender'); // create new tender object
																if (take) {
																	newTender.taken = parseFloat(TenderInfo.amount);
																} else {
																	newTender.given = parseFloat(TenderInfo.amount);
																}
													
																newTender.document_sid = document.sid; // set tender document sid                   
																newTender.creditAuth = TenderInfo.creditAuth; // set authorization code based on return authcode 
																newTender.authorization_code = TenderInfo.creditAuth;
													
																if (MetodoPago == "REDELCOM")
																	newTender.eftdata3 = TenderInfo.card_number;
																if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz"))
																{
																	newTender.eftdata6 = angular.element('#banco')[0].selectedOptions[0].innerText;
																	newTender.eftdata5 = angular.element('#tipocta')[0].selectedOptions[0].innerText;
																}
																	
																newTender.tender_type = tender[0].type;
																newTender.tender_name = MetodoPago;

																if(MetodoPago == "Transferencias Bancarias"){
																	newTender.card_type_name = "TRANSF";
																}else if (MetodoPago == "Devolucion Casa Matriz"){
																	newTender.card_type_name = "NOTACR"
																}else{
																	newTender.card_type_name = MetodoPago;
																}
																
													
																//newTender.creditType = payment.datatarjeta.split('~')[13];
														
													
																ModelService.get('Document', documentParams).then(function (data) {
																	document = data[0];
													
																	document.addTender(newTender).then(function () {
																		ModelService.get('Document', documentParams)
																			.then(function (data) {
																				document = data[0];
																				// Reload page to show added tenders
																				if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																					scope.updateDocument(true);
																				} else {
																					$state.go($state.current, {}, {
																						reload: true
																					})
																				}
																			}, function (error) {
																				NotificationService.addAlert("Cod. 005. " + error, 'Validación');
																			});
																	}, function (error) {
																		NotificationService.addAlert("Pago IZIPAY aprobado pero no registrado en Prism. No vuelva a cobrar; conserve la referencia " + payment.msg.voucherNumber + ". Detalle: " + error, 'Validación');
																	});
													
																}, function (error) {
																	NotificationService.addAlert("Cod. 003. " + error, 'Validación');
																});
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
												
												});
											}	
										}
									});
								}
							});
						
							
						}else{	

							var payload = {
								"amount": parseFloat(tender[0].amount)
							};
							var take = (tender[0].mode.toUpperCase() == 'TAKE');
							var path = take ? "payment" : "refund";
							var newTender = ModelService.create('Tender'); // create new tender object
							if (take) {
								newTender.taken = parseFloat(TenderInfo.amount);
							} else {
								newTender.given = parseFloat(TenderInfo.amount);
							}
				
							newTender.document_sid = document.sid; // set tender document sid                   
							newTender.creditAuth = TenderInfo.creditAuth; // set authorization code based on return authcode 
							newTender.authorization_code = TenderInfo.creditAuth;
				
							if (MetodoPago == "REDELCOM")
								newTender.eftdata3 = TenderInfo.card_number;
							if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz"))
							{
								newTender.eftdata6 = angular.element('#banco')[0].selectedOptions[0].innerText;
								newTender.eftdata5 = angular.element('#tipocta')[0].selectedOptions[0].innerText;
							}
								
							newTender.tender_type = tender[0].type;
							newTender.tender_name = MetodoPago;

							if(MetodoPago == "Transferencias Bancarias"){
								newTender.card_type_name = "TRANSF";
							}else if (MetodoPago == "Devolucion Casa Matriz"){
								newTender.card_type_name = "NOTACR"
							}else{
								newTender.card_type_name = MetodoPago;
							}
							
				
							//newTender.creditType = payment.datatarjeta.split('~')[13];
					
				
							ModelService.get('Document', documentParams).then(function (data) {
								document = data[0];
				
								document.addTender(newTender).then(function () {
									ModelService.get('Document', documentParams)
										.then(function (data) {
											document = data[0];
											// Reload page to show added tenders
											if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
												scope.updateDocument(true);
											} else {
												$state.go($state.current, {}, {
													reload: true
												})
											}
										}, function (error) {
											NotificationService.addAlert("Cod. 005. " + error, 'Validación');
										});
								}, function (error) {
									NotificationService.addAlert("Cod. 004. " + error, 'Validación');
								});
				
							}, function (error) {
								NotificationService.addAlert("Cod. 003. " + error, 'Validación');
							});
						}
					}else if( MetodoPago == "RPSCRE" || MetodoPago == "RPSDEB"  ){
						var NroAutorizacion= angular.element('#creditAuth')[0].value;
						var NroTransaccion = angular.element('#card_number')[0].value;
						if (NroAutorizacion != "" &&  NroTransaccion !="")
						{
							console.log("otrosMediosPagoNOTransbank RPSCRE y RPSDEB");
							var payload = {
								"amount": parseFloat(tender[0].amount)
							};
							var take = (tender[0].mode.toUpperCase() == 'TAKE');
							var path = take ? "payment" : "refund";
							var newTender = ModelService.create('Tender'); // create new tender object
							if (take) {
								newTender.taken = parseFloat(TenderInfo.amount);
							} else {
								newTender.given = parseFloat(TenderInfo.amount);
							}
				
							newTender.document_sid = document.sid; // set tender document sid                   
							newTender.creditAuth = TenderInfo.creditAuth; // set authorization code based on return authcode 
							newTender.authorization_code = TenderInfo.creditAuth;
				
							if (MetodoPago == "REDELCOM")
								newTender.eftdata3 = TenderInfo.card_number;
							if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz"))
							{
								newTender.eftdata6 = angular.element('#banco')[0].selectedOptions[0].innerText;
								newTender.eftdata5 = angular.element('#tipocta')[0].selectedOptions[0].innerText;
							}
								
							newTender.tender_type = tender[0].type;
							newTender.tender_name = MetodoPago;

							if(MetodoPago == "Transferencias Bancarias"){
								newTender.card_type_name = "TRANSF";
							}else if (MetodoPago == "Devolucion Casa Matriz"){
								newTender.card_type_name = "NOTACR"
							}else{
								newTender.card_type_name = MetodoPago;
							}
							
				
							//newTender.creditType = payment.datatarjeta.split('~')[13];
					
				
							ModelService.get('Document', documentParams).then(function (data) {
								document = data[0];
				
								document.addTender(newTender).then(function () {
									ModelService.get('Document', documentParams)
										.then(function (data) {
											document = data[0];
											// Reload page to show added tenders
											if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
												scope.updateDocument(true);
											} else {
												$state.go($state.current, {}, {
													reload: true
												})
											}
										}, function (error) {
											NotificationService.addAlert("Cod. 005. " + error, 'Validación');
										});
								}, function (error) {
									NotificationService.addAlert("Cod. 004. " + error, 'Validación');
								});
				
							}, function (error) {
								NotificationService.addAlert("Cod. 003. " + error, 'Validación');
							});
						}
						else
						{
							NotificationService.addAlert("Falta completar el Nro de Autorización y/o Código Transacción", 'Validación');
						}	
					}
					
					else{
						console.log("Tarjeta de Credito");

						var take = (tender[0].mode.toUpperCase() == 'TAKE');
						var newTender = ModelService.create('Tender'); // create new tender object
						var myTenderType = tender[0].type;
						var myTenderName = tender_name;
						//Manejo manual del tipo y nombre de tender de cara al ProxyEniac
						switch (MetodoPago) {
							case "Tarjeta de Crédito":
							case "Tarjetas Bancarias":
							case "Tarjeta de Credito":
								myTenderType = 2;
								myTenderName = "Credit";
								break;
							case "Tarjeta de Débito":
							case "Tarjeta de  Debito":
								myTenderType = 2;
								myTenderName = "Debit";
								break;
						}
						if(MetodoPago == "Nota de Crédito" && take){
							codigoNC = angular.element('#trackingNC')[0].value;
							valor = codigoNC;
							// Eliminar espacios innecesarios
							codigoNC = codigoNC.replace(/\s+/g, '');
							

							if (!codigoNC.includes('-')) {
								Toast.Error("Formato de Nota de Crédito", "El número debe tener la serie y el correlativo separados por guion (ej. BH01-11).");
								deferred.reject();
							} else {
								// Separar en dos partes
								const [parte1, parte2] = codigoNC.split('-');

								// Formatear (opcional: mayúsculas en la primera parte)
								const parte1Formateada = parte1.toUpperCase();
								const parte2Formateada = parte2;

								const formateado = `${parte1Formateada}-${parte2Formateada}`;
								//TEKAPPY: Prism acepta maximo 20 caracteres en authorization_code
								if (formateado.length > 20) {
									Toast.Error("Formato de Nota de Crédito", "El número " + formateado + " supera los 20 caracteres.");
									deferred.reject();
									return deferred.promise;
								}

								console.log(scope);

								var continuarVenta = true;
								scope.allTenders.forEach(function(item) {
									//TEKAPPY: la NC ahora se graba con tender_name "Nota de Crédito" y el numero en authorization_code / eftdata7
									if(item.tender_name == valor || (item.card_type_name == "Nota de Crédito" && (String(item.authorization_code || "").toUpperCase() == formateado || String(item.eftdata7 || "").toUpperCase() == formateado))){
										Toast.Error("Nota de Crédito ya utilizada", "La Nota de Crédito " + valor + " ya está registrada como pago en esta venta.");
										continuarVenta = false;
									}
								})

								var flag = angular.element("#tiposNc").val()
								
								if (continuarVenta){
									var reqUploadSettings = {
										url: "/api-arpis/Api.php?url=getMontoCodigoNC",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: {
											"tracking_no": formateado,
											"flag": flag,
											"valor": valor
										},
									headers: {
											"accept": "application/json; charset=utf-8;"
										}
									}; 

									var monto = 0;
									var cont = 0;
									$http(reqUploadSettings).then(function (response){
										var jsonResponse = response.data;
										//TEKAPPY: muestra el motivo real en vez de "Nota de Credito invalido"
										if (!jsonResponse || jsonResponse.estado != "ok" || !angular.isArray(jsonResponse.data)) {
											var msgNC = (jsonResponse && jsonResponse.msg) ? String(jsonResponse.msg) : "";
											if (msgNC == "" || msgNC.indexOf("No se encontr") === 0) {
												msgNC = "No se encontró la Nota de Crédito " + formateado + " de tipo \"" + flag + "\" finalizada y sin usar. " +
													"Revise el número y el Tipo Nota de Crédito, o si ya fue utilizada en otra venta.";
											} else {
												msgNC = "No se pudo validar la Nota de Crédito " + formateado + ": " + msgNC;
											}
											Toast.Error("Nota de Crédito no encontrada", msgNC);
											deferred.reject();
											return;
										}
										try{
											jsonResponse.data.forEach(function(item) {
											if (Number(String(item.GIVEN_AMT).replace(',', '.')) > 0) {
												monto = Number(String(item.GIVEN_AMT).replace(',', '.'));
												cont += 1;
											}
											});

											if(monto == 0 || cont > 1){
												Toast.Error("Nota de Crédito sin monto", "La Nota de Crédito " + formateado + " no tiene un monto a favor válido (GIVEN_AMT en 0 o más de un registro). Contacte a soporte.");
												deferred.reject();
												
											}else if(TenderInfo.amount > monto){
												Toast.Error("Monto mayor a la Nota de Crédito", "El monto ingresado (" + TenderInfo.amount + ") es mayor al saldo de la Nota de Crédito " + formateado + " (" + monto + ").");
												deferred.reject();
											}else{
													var newTender = ModelService.create('Tender'); // create new tender object
													
													newTender.taken = parseFloat(TenderInfo.amount);
													
													newTender.document_sid = document.sid; // set tender document sid                   
													//TEKAPPY: TENDER_NAME = "Nota de Crédito"; el numero de la NC va en authorization_code (se muestra como
													//Tracking No) y en eftdata7 (validacion de NC ya usada). eftdata6 = tipo de NC.
													newTender.creditAuth = formateado;
													newTender.authorization_code = formateado;
													newTender.eftdata7 = formateado;
													newTender.tender_type = tender[0].type;
													newTender.tender_name = MetodoPago;
													newTender.eftdata6 = flag;

													newTender.card_type_name = MetodoPago;
											
													ModelService.get('Document', documentParams).then(function (data) {
														document = data[0];
										
														document.addTender(newTender).then(function () {
															ModelService.get('Document', documentParams)
																.then(function (data) {
																	document = data[0];
																	// Reload page to show added tenders
																	if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																		scope.updateDocument(true);
																	} else {
																		$state.go($state.current, {}, {
																			reload: true
																		})
																	}
																}, function (error) {
																	NotificationService.addAlert("Cod. 005. " + error, 'Validación');
																});
														}, function (error) {
															NotificationService.addAlert("Cod. 004. " + error, 'Validación');
														});
										
													}, function (error) {
														NotificationService.addAlert("Cod. 003. " + error, 'Validación');
													});
												
													
											}
									
										}catch(err){
											Toast.Error("Nota de Crédito inválida", "No se pudo leer el monto de la Nota de Crédito " + formateado + ". Contacte a soporte.");
											deferred.reject();
										}
										
										
									}, function (errHttp) {
										//TEKAPPY: error de comunicacion con api-arpis
										Toast.Error("Nota de Crédito: error de comunicación", "No se pudo consultar la Nota de Crédito " + formateado + " (HTTP " + ((errHttp && errHttp.status) || "sin respuesta") + "). Intente nuevamente.");
										deferred.reject();
									});
								}else{
									deferred.reject();
								}
								
							}

							
						}else{
							ModelService.get('Document', documentParams).then(function (data) {
									
								if (take) {
									console.log("Cuotas : ");
									var cuotas = angular.element('#numCuotas').val();
									console.log(cuotas);
									console.log("sid");
									var sidDoc = documentParams.sid;
									console.log(sidDoc);
									console.log("monto");
									console.log(TenderInfo.amount);
								
									NotificationService.ajaxLoader($translate.instant('Cargando'), $translate.instant('ESPERANDO DATÁFONO'));
									var reqSettings = {
										url: "/api-arpis/Api.php?url=sendVentaAProxy",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: {
											"sid": sidDoc,
											"monto": TenderInfo.amount,
											"cuotas": cuotas,
											
										},
										headers: {
											"accept": "application/json; charset=utf-8;",
											"Access-Control-Allow-Origin": "*"
										}
									};
									$http(reqSettings).then(function (response) {
										try {
											console.log(response);
											if(response.status == 202){
												var payment = response.data;
												
												if(payment.estado == "OK"){
													Toast.Success("Pago exitoso", "");
													$(".modal").remove();
													$(".modal-backdrop").remove();

													var jsonRespuesta = payment.datos_proceso;

													if(jsonRespuesta.nombre_tarjeta.length > 30){
														jsonRespuesta.nombre_tarjeta = jsonRespuesta.nombre_tarjeta.substring(0, 30);
													}
													
													ref_auth = jsonRespuesta.rrn_nrn;
													newTender.taken = parseFloat(TenderInfo.amount);
													newTender.document_sid = document.sid; // set tender document sid
													newTender.eftdata19 = jsonRespuesta.nro_recibo;   
													newTender.eftdata15 = jsonRespuesta.nro_sequencia_interna;                
													newTender.creditAuth = jsonRespuesta.cod_autorizacion; // Apro set authorization code based on return authcode 
													newTender.authorization_code = jsonRespuesta.rrn_nrn; //Ref
													newTender.eftdata0 = jsonRespuesta.nro_tarjeta; //
													//newTender.tender_type = ((payment.datatarjeta.split('~')[1] == 0) ? 2 : 2);
													newTender.tender_type = tender[0].type;
												
													newTender.eftdata1 = "";//jsonRespuesta.marca_tarjeta;
													newTender.eftdata2 = jsonRespuesta.nombre_tarjeta;
													if(jsonRespuesta.tipo_tarjeta == "CREDITO"){
														newTender.eftdata3 = "Tarjeta de Crédito";
														newTender.tender_type = 2;
													}else{
														newTender.eftdata3 = "Tarjeta de Débito";
														newTender.tender_type = 11;
													}
													newTender.eftdata4 = jsonRespuesta.nro_cuota;
													newTender.card_type_name = jsonRespuesta.nombre_tarjeta;
													newTender.tender_name =jsonRespuesta.nombre_tarjeta;
													
													ModelService.get('Document', documentParams).then(function (data) {
														document = data[0];
														$(".modal").remove();
														$(".modal-backdrop").remove();
														document.addTender(newTender).then(function () { //add the tender to the document
															ModelService.get('Document', documentParams)
																.then(function (data) {
																	document = data[0];
																	// Reload page to show added tenders
																	if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																		scope.updateDocument(true);
																	} else {
																		$state.go($state.current, {}, {
																			reload: true
																		})
																	}
																}, function (error) {
																	NotificationService.addAlert("Cod. 005. " + error, 'Validación');
																});
														}, function (error) {
															NotificationService.addAlert("Cod. 004. " + error, 'Validación');
														});
													}, function (error) {
														NotificationService.addAlert("Cod. 003. " + error, 'Validación');
													});
													


													$(".modal").remove();
													$(".modal-backdrop").remove();
													
														
													
												}else if(payment.estado == "ERROR"){
													Toast.Error('Respuesta de Redeban', payment.pos_mensaje)
													$(".modal").remove();
													$(".modal-backdrop").remove();
												}
											}else if(response.status == 400){
												Toast.Error('400', 'Problemas en el proceso de pago\nPor favor contacte a soporte');
												$(".modal").remove();
												$(".modal-backdrop").remove();
											}
											
											
											
										} catch (err) {
											$(".modal").remove();
											$(".modal-backdrop").remove();
											NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
									
										}
					
									}, function (response) {
										console.log(response);
										$(".modal").remove();
										$(".modal-backdrop").remove();
										if (response.ErrorCode || response.ErrorText) { // if there is actual error text, show that otherwise show generic error
											NotificationService.addAlert(response.ErrorText, 'Validación');
										} else {
											Toast.Error('Problemas en el proceso de pago', 'Por favor contacte a soporte');
											$(".modal").remove();
											$(".modal-backdrop").remove();
					
											console.log("ACTIVA REEMVIO");
					
											console.log(angular.element("#reTakeButon")[0]);
										}
										ShopperDisplay.Redraw(); // redraw shopper display
									});
					
								} else {
									ppTransbankPaymentService.Initialize(DocumentPersistedData.DocumentInformation.Sid, angular.element('#RefundTenderList')[0].value.split(':')[1]).then(
										function () {
											//deferred.resolve();
											console.log(new Date().getHours() + ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - servicio que reversa el pago ejecutado exitosamente");
					
										},
										function (error) {
											//deferred.reject();
											Toast.Error('Validación', 'Un error ha ocurrido en el proceso de reverso del pago: ' + err.message, null, true);
					
										}
									);
								}
								
							});
						}
			
						
						/*
						let rndId = '';
						const characters = '0123456789';
						const charactersLength = characters.length;
						for (let i = 0; i < 6; i++) {
							rndId += characters.charAt(Math.floor(Math.random() * charactersLength));
						}*/
					}
				}catch(err){
					console.log(err);
				}
				
			}

			function padLeft(str, length) {
				while (str.length < length) {
				str = '0' + str;
				}
				return str;
			}


			function creditTransaction(MetodoPago) {
			
				console.log("Tarjeta de Debito");

				var take = (tender[0].mode.toUpperCase() == 'TAKE');
				var newTender = ModelService.create('Tender'); // create new tender object
				var myTenderType = tender[0].type;
				var myTenderName = tender_name;
				//Manejo manual del tipo y nombre de tender de cara al ProxyEniac
				switch (MetodoPago) {
					case "Tarjeta de Crédito":
					case "Tarjetas Bancarias":
					case "Tarjeta de Credito":
						myTenderType = 2;
						myTenderName = "Credit";
						break;
					case "Tarjeta de Débito":
					case "Tarjeta de  Debito":
						myTenderType = 2;
						myTenderName = "Debit";
						break;
				}

				ModelService.get('Document', documentParams).then(function (data) {
					
					

					if (take) {
                        var izipayAttempt;
                        try {
                            izipayAttempt = IzipayPrism.paymentAttempt(data[0] && data[0].sid, TenderInfo.amount);
                        } catch (error) {
                            NotificationService.addAlert(error.message, 'IZIPAY');
                            return;
                        }

						NotificationService.ajaxLoader('Pago con IZIPAY', 'Siga las instrucciones del PINPAD para completar el pago.');
						console.log(scope);
						var reqSettings = {
							url: "/api-tekappy/Api.php?url=getIzipayPayment",
							method: "POST",
							dataType: "json",
							params: {
									"monto": izipayAttempt.amount,
									"request_id": izipayAttempt.requestId
								},
							headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
						};
					

						$http(reqSettings).then(function (response) {
							try {
								var payment = angular.fromJson(response.data);
                                if (response.headers('X-Izipay-Replayed') === '1' && payment.estado === 'ok') {
                                    $(".modal").remove();
                                    $(".modal-backdrop").remove();
                                    NotificationService.addAlert('IZIPAY devolvió un pago anterior, no un cobro nuevo. Referencia: ' +
                                        (payment.msg.voucherNumber || 'sin referencia') +
                                        '. Revise y concilie el pago con esta venta antes de continuar. No vuelva a cobrar.', 'IZIPAY');
                                    return;
                                }


								if (payment.estado !== "error" && response.status !== 501) {
									
									if(payment.estado == "ok" && payment.msg){
										newTender.taken = izipayAttempt.amount;
										newTender.document_sid = izipayAttempt.documentSid; // set tender document sid                   
										newTender.creditAuth = payment.msg.authNumber; // set authorization code based on return authcode 
										newTender.authorization_code = payment.msg.authNumber;
										newTender.eftdata0 = payment.msg.maskedPAN || (payment.msg.read_type === 'Q' ? 'QR' : '');
										//newTender.tender_type = ((payment.datatarjeta.split('~')[1] == 0) ? 2 : 2);
										//newTender.tender_name = MetodoPago;
										var tipoTender = payment.msg.cardType;
										if(myTenderName === "Credit" || myTenderName === "CREDITO"){
											var actualTenderName = "Tarjeta de Crédito";
										}else{
											var actualTenderName = "Tarjeta de Débito";
											
										}

										// =========================
										// NUEVO: Imprimir voucher IZIPAY (Opción A: NO bloquea el pago)
										// =========================
										
                                        // =========================
										// FIN NUEVO
										// =========================

										newTender.tender_type = 2
										newTender.eftdata2 = payment.msg.transactionBrand;
										newTender.eftdatabscust = payment.msg.voucherClient;
										newTender.eftdatabsmer =  payment.msg.voucherMerchant;
										newTender.eftdata1 = 'IZIPAY:' + payment.msg.currency_code;
										newTender.eftdata3 = payment.msg.read_type === 'Q' ? 'Pago QR' : actualTenderName;
										newTender.eftdata12 = payment.msg.voucherNumber;

										newTender.card_type_name = payment.msg.transactionBrand;
										newTender.tender_name = payment.msg.transactionBrand;
										
										ModelService.get('Document', documentParams).then(function (data) {
											document = data[0];
                                            if (!document || String(document.sid) !== izipayAttempt.documentSid) {
                                                NotificationService.addAlert('Pago aprobado, pero cambió el documento de Prism. Concilie la referencia ' + payment.msg.voucherNumber + ' antes de continuar.', 'IZIPAY');
                                                return;
                                            }
											$(".modal").remove();
											$(".modal-backdrop").remove();
											document.addTender(newTender).then(function () {
                                                IzipayPrism.complete(izipayAttempt.key);
                                                IzipayPrism.printVoucher(payment.msg); //add the tender to the document
												ModelService.get('Document', documentParams)
													.then(function (data) {
														document = data[0];
														// Reload page to show added tenders
														if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
															scope.updateDocument(true);
														} else {
															$state.go($state.current, {}, {
																reload: true
															})
														}
													}, function (error) {
														NotificationService.addAlert("Cod. 005. " + error, 'Validación');
													});
											}, function (error) {
												NotificationService.addAlert("Pago aprobado pero no registrado. Concilie la referencia " + payment.msg.voucherNumber + ". No vuelva a cobrar. Detalle: " + error, 'Validación');
											});
										}, function (error) {
											NotificationService.addAlert("Cod. 003. " + error, 'Validación');
										});
										
										$(".modal").remove();
										$(".modal-backdrop").remove();
									}else{
										NotificationService.addAlert("No se recibio respuesta de la PINPAD", 'Error de comunicación');
										$(".modal").remove();
										$(".modal-backdrop").remove();
									}
									
								} else {
									
									if (!payment.indeterminado) IzipayPrism.complete(izipayAttempt.key);
                                    if (!payment.msg) {
										NotificationService.addAlert("No se obtuvo respuesta. Cod. 002", 'Validación');
									} else {
										console.log(payment.msg);
										NotificationService.addAlert(payment.msg, 'Validación');
									}
									
									ShopperDisplay.Redraw();
									$(".modal").remove();
									$(".modal-backdrop").remove();
								}
							} catch (err) {
								$(".modal").remove();
								$(".modal-backdrop").remove();
								NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');

							}

						}, function (response) {
							$(".modal").remove();
							$(".modal-backdrop").remove();
							if (response.ErrorCode || response.ErrorText) { // if there is actual error text, show that otherwise show generic error
								NotificationService.addAlert(response.ErrorText, 'Validación');
							} else {
								NotificationService.addAlert('5283', 'Validación');
							}
							ShopperDisplay.Redraw(); // redraw shopper display
						});
		
					} else {
						deferred.resolve()
						/*
						ppTransbankPaymentService.Initialize(DocumentPersistedData.DocumentInformation.Sid, angular.element('#RefundTenderList')[0].value.split(':')[1]).then(
							function () {
								//deferred.resolve();
								console.log(new Date().getHours() + ':' + new Date().getMinutes() + ":" + new Date().getSeconds() + " - servicio que reversa el pago ejecutado exitosamente");
		
							},
							function (error) {
								//deferred.reject();
								Toast.Error('Validación', 'Un error ha ocurrido en el proceso de reverso del pago: ' + err.message, null, true);
		
							}
						);*/
					}
					
				});
				/*
				let rndId = '';
				const characters = '0123456789';
				const charactersLength = characters.length;
				for (let i = 0; i < 6; i++) {
					rndId += characters.charAt(Math.floor(Math.random() * charactersLength));
				}*/
				
			}
			
			
			
			console.log("posTenderGive 4");

			var tipoDocumento = scope.document.pos_flag1.substring(0,2);

			//if (blnContinue && (tender[0].type == 0 || tender[0].type == 9 || tender[0].type == 10 || tender[0].type == 15)){
			if (blnContinue && (tender[0].type == 9 || tender[0].type == 10 || tender[0].type == 15)){
				if(tipoDocumento == "61"){
					NotificationService.addAlert('Solo puede usar la opción Devolución Casa Matriz o Efectivo', 'Validación');
					deferred.reject();
				}
			}
			console.log("posTenderGive 5");
			console.log("Scope de devolucion");
			console.log(scope.document);
			console.log(scope.tender);
			var estGiveTarjeta = ""; 
			if(scope.tender.mode == "Give"){
				console.log("estoy en give")
				//console.log(angular.element('#creditType')[0].selectedOptions[0].innerText);

				
				
				try{
					if(angular.element('#creditType')[0].selectedOptions[0].innerText == "Tarjetas Bancarias"){
						var flagsDev = ["07"];
						if(!flagsDev.includes(scope.document.pos_flag1.substring(0,2))){
							NotificationService.addAlert('Solo pude usar la opción Devolución Casa Matriz o Efectivo como método de pago', 'Validación').then(function () {
								// exit the plugin and cancel tender process
								return;
							});
							deferred.reject();
						}else{
							if(angular.element('#tipoProcesamientoCr')[0].value == "ManualCr"){
								var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();
								console.log("1");
								
								if(angular.element('#manualTipoTarjeta')[0].selectedOptions[0].innerText == "Tarjeta de Crédito" ){
									estGiveTarjeta += "11|";  
								}else{
									estGiveTarjeta += "2|"; 
								}

								try{
									var reqSettings = {
										url: "/api-arpis/Api.php?url=logVentas",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: {
											"condicion": "dev",
											"msg": 'Nc de tarjeta, SID :  ' + DocumentPersistedData.DocumentInformation.Sid,
										},
										headers: {
											"accept": "application/json; charset=utf-8;",
											"Access-Control-Allow-Origin": "*"
										}
									};
							
									$http(reqSettings);
									//Busqueda del documento local
									ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid, cols:'*'}).then(function(data){
										console.log(DocumentPersistedData);
										if(data[0].ref_sale_sid != ""){
											ModelService.get('Document',{ sid: data[0].ref_sale_sid }).then(function(dataRef){
												if(dataRef.length > 0){
													var reqFact = {
														url: "/api-arpis/Api.php?url=updateNcFact",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: { 
															"cufe_ref": dataRef[0].custom0 + dataRef[0].custom1 + dataRef[0].custom2 + dataRef[0].custom3, 
															"doc_ref": dataRef[0].tracking_number, 
															"fecha_ref": dataRef[0].custom7,
															"tipo_ref": dataRef[0].custom4,
															"sid": DocumentPersistedData.DocumentInformation.Sid,
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														},
														headers: { 
															"accept":"text/json; charset=ISO-8859-1;", 
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														}
													};
			
													var reqSettings = {
														url: "/api-arpis/Api.php?url=logVentas",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"condicion": "venta",
															"msg": 'Request update NC' + reqFact,
														},
														headers: {
															"accept": "application/json; charset=utf-8;",
															"Access-Control-Allow-Origin": "*"
														}
													};
											
													$http(reqSettings);
													
									
													// Realización de la solicitud
													$http(reqFact).then(function(data) {
														var reqSettings = {
															url: "/api-arpis/Api.php?url=logVentas",
															method: "POST",
															dataType: "json",
															contentType: 'application/json',
															params: {
																"condicion": "venta",
																"msg": 'Respuesta updateNcFact local : ' + data,
															},
															headers: {
																"accept": "application/json; charset=utf-8;",
																"Access-Control-Allow-Origin": "*"
															}
														};
												
														$http(reqSettings);
														console.log(data);
													});
												}else{
													//Busqueda del documento HQ
													var reqDocRef = {
														url: "/api-arpis/Api.php?url=getDocumentoRefConRef",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: { 
															"sid": data[0].ref_sale_sid,
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														},
														headers: { 
															"accept":"text/json; charset=ISO-8859-1;", 
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														}
													};

					
													$http(reqDocRef).then(function(response){
														var responseData = response.data;
														var jsonCredentials = angular.fromJson(responseData);
							
														if(responseData.estado !== 'ok'){
															var reqFact = {
																url: "/api-arpis/Api.php?url=updateNcFact",
																method: "POST",
																dataType: "json",
																contentType: 'application/json',
																params: { 
																	"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
																	"doc_ref": jsonCredentials[0].TRACKING_NO, 
																	"fecha_ref": jsonCredentials[0].CUSTOM7,
																	"tipo_ref": jsonCredentials[0].CUSTOM4,
																	"sid": DocumentPersistedData.DocumentInformation.Sid,
																	"auth-session":sessionStorage.getItem("PRISMAUTH")
																},
																headers: { 
																	"accept":"text/json; charset=ISO-8859-1;", 
																	"auth-session":sessionStorage.getItem("PRISMAUTH")
																}
															};

															var reqSettings = {
																url: "/api-arpis/Api.php?url=logVentas",
																method: "POST",
																dataType: "json",
																contentType: 'application/json',
																params: {
																	"condicion": "venta",
																	"msg": 'Request update NC' + reqFact,
																},
																headers: {
																	"accept": "application/json; charset=utf-8;",
																	"Access-Control-Allow-Origin": "*"
																}
															};
													
															$http(reqSettings);
															
											
															// Realización de la solicitud
															$http(reqFact).then(function(data) {
																var reqSettings = {
																	url: "/api-arpis/Api.php?url=logVentas",
																	method: "POST",
																	dataType: "json",
																	contentType: 'application/json',
																	params: {
																		"condicion": "venta",
																		"msg": 'Respuesta updateNcFact HQ: ' + data,
																	},
																	headers: {
																		"accept": "application/json; charset=utf-8;",
																		"Access-Control-Allow-Origin": "*"
																	}
																};
														
																$http(reqSettings);
																console.log(data);
															});
														}else{
															//Seteo de valores de rpro9
															try{
																var reqRpro9 = {
																	url: "/api-arpis/Api.php?url=updateNcFact",
																	method: "POST",
																	dataType: "json",
																	contentType: 'application/json',
																	params: { 
																		"cufe_ref": sessionStorage.getItem("cufe_ref"), 
																		"doc_ref": sessionStorage.getItem("doc_ref"), 
																		"fecha_ref": sessionStorage.getItem("fecha_ref"),
																		"tipo_ref": "",
																		"sid": DocumentPersistedData.DocumentInformation.Sid,
																		"auth-session":sessionStorage.getItem("PRISMAUTH")
																	},
																	headers: { 
																		"accept":"text/json; charset=ISO-8859-1;", 
																		"auth-session":sessionStorage.getItem("PRISMAUTH")
																	}
																};
																
												
																// Realización de la solicitud
																$http(reqRpro9).then(function(data) {
																	console.log(data);
																	
																});
								
															}catch(err){
																console.log(err);
															}
														}
													});
												}
												
											})
										}else{
											//Busqueda del documento HQ
											var reqDocRef = {
												url: "/api-arpis/Api.php?url=getDocumentoRef",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};

					
											$http(reqDocRef).then(function(response){
												var responseData = response.data;
												var jsonCredentials = angular.fromJson(responseData);
					
												if(responseData.estado !== 'ok'){
													var reqFact = {
														url: "/api-arpis/Api.php?url=updateNcFact",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: { 
															"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
															"doc_ref": jsonCredentials[0].TRACKING_NO, 
															"fecha_ref": jsonCredentials[0].CUSTOM7,
															"tipo_ref": jsonCredentials[0].CUSTOM4,
															"sid": DocumentPersistedData.DocumentInformation.Sid,
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														},
														headers: { 
															"accept":"text/json; charset=ISO-8859-1;", 
															"auth-session":sessionStorage.getItem("PRISMAUTH")
														}
													};

													var reqSettings = {
														url: "/api-arpis/Api.php?url=logVentas",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"condicion": "venta",
															"msg": 'Request update NC' + reqFact,
														},
														headers: {
															"accept": "application/json; charset=utf-8;",
															"Access-Control-Allow-Origin": "*"
														}
													};
											
													$http(reqSettings);
													
									
													// Realización de la solicitud
													$http(reqFact).then(function(data) {
														var reqSettings = {
															url: "/api-arpis/Api.php?url=logVentas",
															method: "POST",
															dataType: "json",
															contentType: 'application/json',
															params: {
																"condicion": "venta",
																"msg": 'Respuesta updateNcFact HQ: ' + data,
															},
															headers: {
																"accept": "application/json; charset=utf-8;",
																"Access-Control-Allow-Origin": "*"
															}
														};
												
														$http(reqSettings);
														console.log(data);
													});
												}else{
													//Seteo de valores de rpro9
													try{
														var reqRpro9 = {
															url: "/api-arpis/Api.php?url=updateNcFact",
															method: "POST",
															dataType: "json",
															contentType: 'application/json',
															params: { 
																"cufe_ref": sessionStorage.getItem("cufe_ref"), 
																"doc_ref": sessionStorage.getItem("doc_ref"), 
																"fecha_ref": sessionStorage.getItem("fecha_ref"),
																"tipo_ref": "",
																"sid": DocumentPersistedData.DocumentInformation.Sid,
																"auth-session":sessionStorage.getItem("PRISMAUTH")
															},
															headers: { 
																"accept":"text/json; charset=ISO-8859-1;", 
																"auth-session":sessionStorage.getItem("PRISMAUTH")
															}
														};
														
										
														// Realización de la solicitud
														$http(reqRpro9).then(function(data) {
															console.log(data);
															
														});
						
													}catch(err){
														console.log(err);
													}
												}
											});
										}
									});
									
								}catch(err){
									console.log(err);
								}
								
								scope.tender.creditType = estGiveTarjeta + tipoNombreSeleccionado;

								
							}else{
								console.log("2");
								var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();
								estGiveTarjeta += "2|"; 
								
								scope.tender.creditType = estGiveTarjeta + tipoNombreSeleccionado;
							}
						}



						
						
					}else if(angular.element('#creditType')[0].selectedOptions[0].innerText == "Mercado Pago Online" || angular.element('#creditType')[0].selectedOptions[0].innerText == "Devolución Casa Matriz" || angular.element('#creditType')[0].selectedOptions[0].innerText == "Devolucion Casa Matriz"){
						
						try{
							//Busqueda del documento local
							ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid, cols:'*'}).then(function(data){
								console.log(DocumentPersistedData);
								if(data[0].ref_sale_sid != ""){
									ModelService.get('Document',{ sid: data[0].ref_sale_sid }).then(function(dataRef){
										if(dataRef.length > 0){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": dataRef[0].custom0 + dataRef[0].custom1 + dataRef[0].custom2 + dataRef[0].custom3, 
													"doc_ref": dataRef[0].tracking_number, 
													"fecha_ref": dataRef[0].custom7,
													"tipo_ref": dataRef[0].custom4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
											
							
											// Realización de la solicitud
											$http(reqFact).then(function(data) {
												
													var reqSettings = {
														url: "/api-arpis/Api.php?url=logVentas",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"condicion": "venta",
															"msg": 'Respuesta updateNcFact local : ' + data,
														},
														headers: {
															"accept": "application/json; charset=utf-8;",
															"Access-Control-Allow-Origin": "*"
														}
													};
											
													$http(reqSettings);
													console.log(data);
												console.log(data);
											});
										}else{
										//Busqueda del documento HQ
										var reqDocRef = {
											url: "/api-arpis/Api.php?url=getDocumentoRefConRef",
											method: "POST",
											dataType: "json",
											contentType: 'application/json',
											params: { 
												"sid": data[0].ref_sale_sid,
												"auth-session":sessionStorage.getItem("PRISMAUTH")
											},
											headers: { 
												"accept":"text/json; charset=ISO-8859-1;", 
												"auth-session":sessionStorage.getItem("PRISMAUTH")
											}
										};
			
									$http(reqDocRef).then(function(response){
										var responseData = response.data;
										var jsonCredentials = angular.fromJson(responseData);
			
										if(responseData.estado !== 'ok'){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
													"doc_ref": jsonCredentials[0].TRACKING_NO, 
													"fecha_ref": jsonCredentials[0].CUSTOM7,
													"tipo_ref": jsonCredentials[0].CUSTOM4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
											
							
											// Realización de la solicitud
											$http(reqFact).then(function(data) {
												var reqSettings = {
													url: "/api-arpis/Api.php?url=logVentas",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: {
														"condicion": "venta",
														"msg": 'Respuesta updateNcFact HQ : ' + data,
													},
													headers: {
														"accept": "application/json; charset=utf-8;",
														"Access-Control-Allow-Origin": "*"
													}
												};
										
												$http(reqSettings);
												console.log(data);
											});
										}else{
											//Seteo de valores de rpro9
											try{
												var reqRpro9 = {
													url: "/api-arpis/Api.php?url=updateNcFact",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: { 
														"cufe_ref": sessionStorage.getItem("cufe_ref"), 
														"doc_ref": sessionStorage.getItem("doc_ref"), 
														"fecha_ref": sessionStorage.getItem("fecha_ref"),
														"tipo_ref": "",
														"sid": DocumentPersistedData.DocumentInformation.Sid,
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													},
													headers: { 
														"accept":"text/json; charset=ISO-8859-1;", 
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													}
												};
												
								
												// Realización de la solicitud
												$http(reqRpro9).then(function(data) {
													console.log(data);
													
												});
				
											}catch(err){
												console.log(err);
											}
										}
									});	
										}

										
									})
								}else{
									//Busqueda del documento HQ
									var reqDocRef = {
										url: "/api-arpis/Api.php?url=getDocumentoRef",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: { 
											"sid": DocumentPersistedData.DocumentInformation.Sid,
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										},
										headers: { 
											"accept":"text/json; charset=ISO-8859-1;", 
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										}
									};
			
									$http(reqDocRef).then(function(response){
										var responseData = response.data;
										var jsonCredentials = angular.fromJson(responseData);
			
										if(responseData.estado !== 'ok'){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
													"doc_ref": jsonCredentials[0].TRACKING_NO, 
													"fecha_ref": jsonCredentials[0].CUSTOM7,
													"tipo_ref": jsonCredentials[0].CUSTOM4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
											
							
											// Realización de la solicitud
											$http(reqFact).then(function(data) {
												var reqSettings = {
													url: "/api-arpis/Api.php?url=logVentas",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: {
														"condicion": "venta",
														"msg": 'Respuesta updateNcFact HQ : ' + data,
													},
													headers: {
														"accept": "application/json; charset=utf-8;",
														"Access-Control-Allow-Origin": "*"
													}
												};
										
												$http(reqSettings);
												console.log(data);
											});
										}else{
											//Seteo de valores de rpro9
											try{
												var reqRpro9 = {
													url: "/api-arpis/Api.php?url=updateNcFact",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: { 
														"cufe_ref": sessionStorage.getItem("cufe_ref"), 
														"doc_ref": sessionStorage.getItem("doc_ref"), 
														"fecha_ref": sessionStorage.getItem("fecha_ref"),
														"tipo_ref": "",
														"sid": DocumentPersistedData.DocumentInformation.Sid,
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													},
													headers: { 
														"accept":"text/json; charset=ISO-8859-1;", 
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													}
												};
												
								
												// Realización de la solicitud
												$http(reqRpro9).then(function(data) {
													console.log(data);
													
												});
				
											}catch(err){
												console.log(err);
											}
										}
									});
								}
							});
							
						}catch(err){
							console.log(err);
						}
					}else{
						if(angular.element('#creditType')[0].selectedOptions[0].innerText == "Tarjetas Bancarias"){
							var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();
							estGiveTarjeta += "2|"; 
							
							scope.tender.creditType = estGiveTarjeta + tipoNombreSeleccionado;
						}

						
					}
				} catch (error) {
					
				}
				
					
				
			}
			console.log(scope.tender);
			
			
			if (blnContinue && (tender[0].type == 11 || tender[0].type == 2)) {
				var MetodoPago ="";
				MetodoPago = angular.element('#creditType')[0].selectedOptions[0].innerText;
				
				var blnTCValida = false;
				scope.creditCardTypes.forEach(cc => {
				if (cc.name == MetodoPago) {
					blnTCValida=true;
				}
				});
				
				if (blnTCValida)
				{
			
					console.log("posTenderGive 5.1");
					console.log("Este es la cantidad")
					
					console.log("A" + angular.element('#CreditCard')[0].value);
					
					
					//console.log($scope.devRef);
					/*validar que no se este pagando mas que el saldo pendiente*/
					var saldoPendiente = 0;
					scope.document.tenders.forEach(t => {
						saldoPendiente += t.amount;
					});
					var MontoPagoTC=angular.element('#CreditCard')[0].value;
					MontoPagoTC = MontoPagoTC.replace('$', '');
					MontoPagoTC = MontoPagoTC.replace('S/', '');
					MontoPagoTC = MontoPagoTC.replace(',', '');
					console.log("Quita peso : " + MontoPagoTC);
					//MontoPagoTC = parseFloat(MontoPagoTC.replace(",", "."))
					tender[0].amount = MontoPagoTC;
					
						
					console.log("E " + parseFloat(tender[0].amount));
					console.log(Math.abs((scope.document.transaction_total_amt-saldoPendiente)));
					
					
					
					
					if (
						Math.round(MontoPagoTC) >
						Math.round(Math.abs(scope.document.transaction_total_amt - saldoPendiente))
					) {
						NotificationService.addAlert(
							'No puede generar un pago por un monto mayor al total de la compra',
							'Validación'
						).then(function () {
							deferred.reject();
							return;
						});
					}
					else{
					
						if (tender[0].type == 2 && (MetodoPago != "Tarjeta de Debito" && MetodoPago != "Tarjetas Bancarias" && MetodoPago != "Tarjeta de Débito" && MetodoPago != "YAPE_NIUBIZ" && MetodoPago != "PLIN_NIUBIZ")){
						
							console.log("posTenderGive 6");
							if (MetodoPago =="Transferencias Bancarias" && angular.element('#creditAuth')[0].value=="")
								NotificationService.addAlert('Debe ingresar el Nro de Confirmación de la Transferencia', 'Validación');
							else
							{
								console.log("posTenderGive 7");
								if (MetodoPago=="Seleccionar...")
								{
									NotificationService.addAlert('Por favor seleccione el Medio de Pago a usar', 'Validación');
								}
								else
								{
									console.log("posTenderGive 8");
									if (tender[0].mode.toUpperCase() == 'TAKE') {
				
										if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz"))
										{
											NotificationService.addAlert('La forma de pago "Devolución Casa Matriz" solo puede usarse para devoluciones de dinero', 'Validación');
										}
										else{
											var saldoPendiente = 0;
											scope.document.tenders.forEach(t => {
												saldoPendiente += t.amount;
											});
											/*
											var MontoPagoTC=angular.element('#CreditCard')[0].value;
											var intMontoPagoTC= MontoPagoTC.replace('$', '').replace(',', '');
											*/
											if (MontoPagoTC > tender[0].amount)
											{
												NotificationService.addAlert('No puede generar un Pago con este medio de pago por un monto mayor al total de la compra', 'Validación').then(function () {
													// exit the plugin and cancel tender process
													deferred.reject();
													return;
												});
											}
											else
											{
												ModelService.get('Document', documentParams).then(function (data) {
													// process credit card transaction without CED
													try {
														otrosMediosPagoNOTransbank(MetodoPago, TenderInfo);
													} catch (err) {
							
														NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
							
													}
												});
											}
											
										}
										
										

										
										
									} else { //es give
										console.log("give");
										//var blnPuedeDevolverEnMercadoPagoOnline=false;
										var promiseA = null;
										//Verificar si es una NC que viene de una factuta o boleta de SHOPIFY o MULTIVENDE para permitir devolucio en MERCADO PALGO ONLINE

										var blnPuedeDevolverEnMercadoPagoOnline= MetodoPagoService.OrigenDevolucion(scope.document.pos_flag1.substring(0, 2), scope.document.ref_sale_sid,scope.document.comment1);
										
										blnPuedeDevolverEnMercadoPagoOnline.then(function(resultPuedeDevolverEnMercadoPagoOnline) { 
											if ((resultPuedeDevolverEnMercadoPagoOnline) && (MetodoPago != "Mercado Pago Online"))
											{
												NotificationService.addAlert('Solo puede usar la opción Mercado Pago Online como método de pago de la devolución ya que el documento original viene de SHOPIFY o MULTIVENDE', 'Validación').then(function () {
													// exit the plugin and cancel tender process
													deferred.reject();
													return;
												});

											}
											else if (resultPuedeDevolverEnMercadoPagoOnline==false)
											{
												console.log("employee info: ", $rootScope.sessionInfo);
												console.log("MetodoPago info: ", MetodoPago);
												
												//si usuario es SYSADMIN, y medios de pago RDCDEB ó RDCCRE
												if(($rootScope.sessionInfo?.employeename === 'SYSADMIN' && ['RDCDEB', 'RDCCRE'].includes(MetodoPago)) ||  (MetodoPago == "Mercado Pago Online" )){
													if(MetodoPago == "Mercado Pago Online" ){
														if (angular.element('#creditAuth').value ==""){
															NotificationService.addAlert('El nro de autorización es requerido', 'Validación');
															deferred.reject();
														}else{
															if (angular.element('#card_number').value==""){
																NotificationService.addAlert('El código de transacción es requerido', 'Validación');
																deferred.reject();
															}else{
																deferred.resolve();
															}	
														}			
													}else{	
														deferred.resolve();
													}
												} else if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz") || MetodoPago == "PowerPay") {
													if (angular.element('#creditAuth')[0].value!=""){
															
														//deferred.resolve();
														//*******************CODIGO ENIAC**************************
														ModelService.get('Document', documentParams).then(function (data) {
															// process credit card transaction without CED
															try {
																otrosMediosPagoNOTransbank(MetodoPago, TenderInfo);
															} catch (err) {
								
																NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
								
															}
														});
														//*********************************************************
							
														
													}
													else{
														NotificationService.addAlert('El nro de la cuenta es requerida', 'Validación');
													}
													
												} else if(MetodoPago == "Tarjeta de Crédito"){
													console.log("Devolucion tarjeta de credito");

													var tenderData = "";
													function checkMedioDePago(){
														getDocumentoRef().then(function(data){
															
						
															if(data == "0" || data == "" || data == null){
																console.log("No se encontro sid de referencia");
																//showCoordenadas();
																realizarDevolucion();
															}else{
																console.log(data[0].created_datetime);


																//Obtiene el tender
																var reqSettings = {
																	url: "/api-arpis/Api.php?url=getDocumentoHQ",
																	method: "POST",
																	dataType: "json",
																	contentType: 'application/json',
																	params: {
																		"sid": data,
																	},
																	headers: {
																		"accept": "application/json; charset=utf-8;",
																		"Access-Control-Allow-Origin": "*"
																	}
																};
													
																$http(reqSettings).then(function(response){
						
																	console.log("Respuesta HQ");
																	console.log(response);
																	var mismoTipo = false;
																	try{
																		if(response.data.estado == "error"){
																			realizarDevolucion()
																		}
																	}catch(err){
																		deferred.resolve();
																	}
																	response.data.forEach(venta =>{
																		console.log(venta.TENDER_TYPE);
																		var tenderInt;
						
																		try{
																			tenderInt = parseInt(venta.TENDER_TYPE, 10);
																		}catch(err){
																			tenderInt = venta.TENDER_TYPE;
																		}
																	
																		if(tenderInt == 2 || tenderInt == 11){
																			tenderData += venta.TENDER_TYPE + "|";
																			mismoTipo = true;
																		}
																	});
																	
																	if(mismoTipo){
																		realizarDevolucion();
																	}else{
																		//showCoordenadas();
																		realizarDevolucion();
																	}
															
																});
																	
															}
														});
													}
													
													function getDocumentoRef(){
														return ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
															console.log("data");
															console.log(data);	
															//Obtiene el sid de referencia
															try{
																var sidDocumentoDev = data[0].ref_sale_sid;
																return sidDocumentoDev;
															}catch(err){
																return "0";   
															}            
														});
													}
													function showCoordenadas(){
														var modalOptions = {
															closeButtonText : 'Volver',
															actionButtonText : 'Continuar (coordenadas)',
															bodyText : 'Metodos de pago no coincide con el original',
															headerText : "Validar"					
														};
													
														modalService.showModal({}, modalOptions).then(function (confirm) {
															if(confirm == "Si"){
																return true;
															}else{
																return false;
															}
														}).then(function(continuar){
															if(continuar){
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
																ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function (result) 
																{ 
																	console.log("Resultado de coordenadas");
																	console.log(result);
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
																		return alertService.showModal({}, modalOptions)
																			.then(function (result) {
																				seguirDev = false;
																			});
																	}else{
																		if(result == 'No'){
																			seguirDev = false;
																		}else{
																			ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
																				var reqUploadSettings = {
																					url: "/api-arpis/Api.php?url=getCoordenadas",
																					method: "POST",
																					dataType: "json",
																					contentType: 'application/json',
																					params: {
																						"json": result,
																						"tienda": data[0].store_number,
																						"opcion": "IMPCOORD1",
																					},
																				headers: {
																						"accept": "application/json; charset=utf-8;"
																					}
																				}; 
																				$http(reqUploadSettings).then(function (responseUpload) {
																					var respuesta = responseUpload.data;
																					if (respuesta.estado == "error") {
																						realizarDevolucion();
																						/*
																						var modalOptions555 = {
																						closeButtonText: 'Cerrar',
																						headerText: 'Error',
																						bodyText1: 'Error: '+respuesta.msg,
																						bodyText2: ''
																						};
																						setTimeout(function () { waitingDialog.hide(); }, 0);
																						alertService.showModal({}, modalOptions555)
																						.then(function (result) {
																							deferred.reject()
																						});*/
																					}else{
																						if(respuesta[0].ESTADO != "1"){
																							var modalOptions555 = {
																							closeButtonText: 'Cerrar',
																							headerText: 'Error',
																							bodyText1: 'Las coordenadas ingresadas no son validas',
																							bodyText2: ''
																							};
																							setTimeout(function () { waitingDialog.hide(); }, 0);
																							alertService.showModal({}, modalOptions555)
																							.then(function (result) {
																								deferred.reject()
																							});
																						}else{
																							realizarDevolucion();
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
																			
																			});
																		}	
																	}
																});
															}
														});
													}
													
													function realizarDevolucion(){
														//Seguir con la devolución
														var seleccion = angular.element("#tipoProcesamientoCr")[0].value
													
														console.log("Seleccion :", seleccion)
														//console.log("Este es el scope");
														//var scopeManual = angular.element('[ng-show="thisTransactionTender.card_type_name"]');
														//console.log(scopeManual);
														//angular.element('#creditType')[0].value = "AMEX"
														//console.log();
													
														if(seleccion == "ManualCr"){
															//NotificationService.addAlert("No se puede hacer una devolución manual con tarjeta", "Error");
															
															deferred.resolve();
														}else{
															var documentSid = DocumentPersistedData.DocumentInformation.Sid;
															var thisDocument;
															ModelService.get('Document',{sid:documentSid,cols:'*,item.*,coupon.*,discount.*'}).then(function(data){
																thisDocument = data[0];
																console.log("Primero");
																console.log(thisDocument);
																var documentSidRef =  thisDocument.ref_sale_sid
																ModelService.get('Document',{sid:documentSidRef,cols:'*,tender.*'}).then(function(data){
																	try{
																		thisDocument= data[0];
																		//console.log("Codigo de auth");
																		//console.log(thisDocument);
																	}catch(err){
																		console.log(err)
																	}
														
																	//console.log("Scope");
																	//console.log($scope);
																	console.log("Codigo devolucion");
																	console.log(angular.element("#devRefbtn")[0].value);
																	console.log(tender[0].amount);
																	//NotificationService.ajaxLoader($translate.instant('TDC'), $translate.instant('P-T'));
																	var reqSettings = {
																		url: "/api-arpis/Api.php?url=sendDevolucionAProxy",
																		method: "POST",
																		dataType: "json",
																		contentType: 'application/json',
																		params: {
																			"sid": documentSidRef,
																			"monto": tender[0].amount,
																			"ticket": angular.element("#devRefbtn")[0].value,
																		},
																		headers: {
																			"accept": "application/json; charset=utf-8;",
																			"Access-Control-Allow-Origin": "*"
																		}
																	};
																	$http(reqSettings).then(function (response) {
																		console.log(response);
						
																		if(response.status == 202){
																			var payment = response.data;
																			if(payment.estado == "OK"){

																				tenderData += angular.element("#manualNombreTipoTarjetaIntegrado").val();
																				scope.tender.creditType = tenderData;
																				if($rootScope.sessionInfo?.employeename === 'SYSADMIN' && ['RDCDEB', 'RDCCRE'].includes(MetodoPago) ){
																					deferred.resolve();
																				} else if ((MetodoPago == "Devolucion Casa Matriz") || (MetodoPago == "Devolución Casa Matriz")) {
																					NotificationService.addAlert('Solo puede usar la opción Devolución Casa Matriz o Efectivo como método de pago', 'Validación').then(function () {
																						// exit the plugin and cancel tender process
																						deferred.reject();
																						return;
																					});
																				}else{
																					deferred.resolve();
																				}
													
																				
																			}else if(payment.estado == "ERROR"){
																				Toast.Error('Respuesta de Redeban', payment.pos_mensaje)
																				$(".modal").remove();
																				$(".modal-backdrop").remove();
																				deferred.reject();
																			}
																			
																			else if(response.status == 400){
																				Toast.Error('400', 'Problemas en el proceso de pago\nPor favor contacte a soporte');
																				$(".modal").remove();
																				$(".modal-backdrop").remove();
																			}
																			
																		}
																	});
																	$(".modal").remove();
																	$(".modal-backdrop").remove();
														
																})
															});
														}
														
													}

													try{
														//Busqueda del documento local
														ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid, cols:'*'}).then(function(data){
															console.log(DocumentPersistedData);
															if(data[0].ref_sale_sid != ""){
																ModelService.get('Document',{ sid: data[0].ref_sale_sid }).then(function(dataRef){
																	if(dataRef.length > 0){
																		var reqFact = {
																			url: "/api-arpis/Api.php?url=updateNcFact",
																			method: "POST",
																			dataType: "json",
																			contentType: 'application/json',
																			params: { 
																				"cufe_ref": dataRef[0].custom0 + dataRef[0].custom1 + dataRef[0].custom2 + dataRef[0].custom3, 
																				"doc_ref": dataRef[0].tracking_number, 
																				"fecha_ref": dataRef[0].custom7,
																				"tipo_ref": dataRef[0].custom4,
																				"sid": DocumentPersistedData.DocumentInformation.Sid,
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			},
																			headers: { 
																				"accept":"text/json; charset=ISO-8859-1;", 
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			}
																		};
																		
														
																		// Realización de la solicitud
																		$http(reqFact).then(function(data) {
																			console.log(data);
																		});
																	}else{
																		//Busqueda del documento HQ
																		var reqDocRef = {
																			url: "/api-arpis/Api.php?url=getDocumentoRefConRef",
																			method: "POST",
																			dataType: "json",
																			contentType: 'application/json',
																			params: { 
																				"sid": data[0].ref_sale_sid,
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			},
																			headers: { 
																				"accept":"text/json; charset=ISO-8859-1;", 
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			}
																		};
										
																$http(reqDocRef).then(function(response){
																	var responseData = response.data;
																	var jsonCredentials = angular.fromJson(responseData);
										
																	if(responseData.estado !== 'ok'){
																		var reqFact = {
																			url: "/api-arpis/Api.php?url=updateNcFact",
																			method: "POST",
																			dataType: "json",
																			contentType: 'application/json',
																			params: { 
																				"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
																				"doc_ref": jsonCredentials[0].TRACKING_NO, 
																				"fecha_ref": jsonCredentials[0].CUSTOM7,
																				"tipo_ref": jsonCredentials[0].CUSTOM4,
																				"sid": DocumentPersistedData.DocumentInformation.Sid,
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			},
																			headers: { 
																				"accept":"text/json; charset=ISO-8859-1;", 
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			}
																		};
																		
														
																		// Realización de la solicitud
																		$http(reqFact).then(function(data) {
																			console.log(data);
																		});
																	}else{
																		//Seteo de valores de rpro9
																		try{
																			var reqRpro9 = {
																				url: "/api-arpis/Api.php?url=updateNcFact",
																				method: "POST",
																				dataType: "json",
																				contentType: 'application/json',
																				params: { 
																					"cufe_ref": sessionStorage.getItem("cufe_ref"), 
																					"doc_ref": sessionStorage.getItem("doc_ref"), 
																					"fecha_ref": sessionStorage.getItem("fecha_ref"),
																					"tipo_ref": "",
																					"sid": DocumentPersistedData.DocumentInformation.Sid,
																					"auth-session":sessionStorage.getItem("PRISMAUTH")
																				},
																				headers: { 
																					"accept":"text/json; charset=ISO-8859-1;", 
																					"auth-session":sessionStorage.getItem("PRISMAUTH")
																				}
																			};
																			
															
																			// Realización de la solicitud
																			$http(reqRpro9).then(function(data) {
																				console.log(data);
																			
																			});
											
																		}catch(err){
																			console.log(err);
																		}
																	}
																});
																	}
																	
																})
															}else{
																//Busqueda del documento HQ
																var reqDocRef = {
																	url: "/api-arpis/Api.php?url=getDocumentoRef",
																	method: "POST",
																	dataType: "json",
																	contentType: 'application/json',
																	params: { 
																		"sid": DocumentPersistedData.DocumentInformation.Sid,
																		"auth-session":sessionStorage.getItem("PRISMAUTH")
																	},
																	headers: { 
																		"accept":"text/json; charset=ISO-8859-1;", 
																		"auth-session":sessionStorage.getItem("PRISMAUTH")
																	}
																};
										
																$http(reqDocRef).then(function(response){
																	var responseData = response.data;
																	var jsonCredentials = angular.fromJson(responseData);
										
																	if(responseData.estado !== 'ok'){
																		var reqFact = {
																			url: "/api-arpis/Api.php?url=updateNcFact",
																			method: "POST",
																			dataType: "json",
																			contentType: 'application/json',
																			params: { 
																				"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
																				"doc_ref": jsonCredentials[0].TRACKING_NO, 
																				"fecha_ref": jsonCredentials[0].CUSTOM7,
																				"tipo_ref": jsonCredentials[0].CUSTOM4,
																				"sid": DocumentPersistedData.DocumentInformation.Sid,
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			},
																			headers: { 
																				"accept":"text/json; charset=ISO-8859-1;", 
																				"auth-session":sessionStorage.getItem("PRISMAUTH")
																			}
																		};
																		
														
																		// Realización de la solicitud
																		$http(reqFact).then(function(data) {
																			console.log(data);
																		});
																	}else{
																		//Seteo de valores de rpro9
																		try{
																			var reqRpro9 = {
																				url: "/api-arpis/Api.php?url=updateNcFact",
																				method: "POST",
																				dataType: "json",
																				contentType: 'application/json',
																				params: { 
																					"cufe_ref": sessionStorage.getItem("cufe_ref"), 
																					"doc_ref": sessionStorage.getItem("doc_ref"), 
																					"fecha_ref": sessionStorage.getItem("fecha_ref"),
																					"tipo_ref": "",
																					"sid": DocumentPersistedData.DocumentInformation.Sid,
																					"auth-session":sessionStorage.getItem("PRISMAUTH")
																				},
																				headers: { 
																					"accept":"text/json; charset=ISO-8859-1;", 
																					"auth-session":sessionStorage.getItem("PRISMAUTH")
																				}
																			};
																			
															
																			// Realización de la solicitud
																			$http(reqRpro9).then(function(data) {
																				console.log(data);
																			
																			});
											
																		}catch(err){
																			console.log(err);
																		}
																	}
																});
															}
														});
														
													}catch(err){
														console.log(err);
													}
													
													var reqSettings = {
														url: "/api-arpis/Api.php?url=getConfiguracion",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"opc": "ACTIVAR_DEVOLUCIONES",
														},
														headers: {
															"accept": "application/json; charset=utf-8;",
															"Access-Control-Allow-Origin": "*"
														}
													};
													$http(reqSettings).then(function (response) {
														try{
															var respuesta = response.data[0].ACTIVO;
															if(respuesta == 1){
																checkMedioDePago();
															}else{
																realizarDevolucion();
															}
														}catch(err)
														{
															realizarDevolucion();
														}
														
													});
													

												}else if(MetodoPago == "Nota de Crédito"){
													//TEKAPPY (17-12-2026): al DAR una Nota de Credito (vuelto/devolucion) el pago se graba con el mismo nombre
													//que al recibirla (tender_name / card_type_name = "Nota de Crédito"). Sin validaciones nuevas: misma logica.
													var newTenderNC = ModelService.create('Tender');
													newTenderNC.given = parseFloat(tender[0].amount);
													newTenderNC.document_sid = DocumentPersistedData.DocumentInformation.Sid;
													newTenderNC.tender_type = tender[0].type;
													newTenderNC.tender_name = MetodoPago;
													newTenderNC.card_type_name = MetodoPago;
													ModelService.get('Document', documentParams).then(function (data) {
														document = data[0];
														document.addTender(newTenderNC).then(function () {
															ModelService.get('Document', documentParams).then(function (data) {
																document = data[0];
																if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																	scope.updateDocument(true);
																} else {
																	$state.go($state.current, {}, { reload: true });
																}
															}, function (error) { NotificationService.addAlert("Cod. 015. " + error, 'Validación'); });
														}, function (error) { NotificationService.addAlert("Cod. 014. " + error, 'Validación'); });
													}, function (error) { NotificationService.addAlert("Cod. 013. " + error, 'Validación'); });
												}else {
													

													NotificationService.addAlert('Solo puede usar la opción Devolución Casa Matriz o Efectivo como método de pago', 'Validación').then(function () {
														// exit the plugin and cancel tender process
														deferred.reject();
														return;
													});
												}
											}
											else
											{
												if (angular.element('#creditAuth')[0].value!=""){
													ModelService.get('Document', documentParams).then(function (data) {
														// process credit card transaction without CED
														try {
															otrosMediosPagoNOTransbank(MetodoPago, TenderInfo);
														} catch (err) {
							
															NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
							
														}
													});
												}
												else
												{
													NotificationService.addAlert('EL Nro de Autorización es requerido', 'Validación');
												}

												
											}

										});
											
										
										
										
										
										
									
										
										
									
			
									}
								}
							}

						
						} else {
							console.log("posTenderGive 9");
							if ((tender[0].mode.toUpperCase() == 'TAKE')) {

								var saldoPendiente = 0
								scope.document.tenders.forEach(t => {
									saldoPendiente += t.amount;
								});
								var MontoPagoTC=angular.element('#CreditCard')[0].value;
								MontoPagoTC = MontoPagoTC.replace('$', '');
								MontoPagoTC = MontoPagoTC.replace('S/', '');
								MontoPagoTC = MontoPagoTC.replace(',', '');

								if (MontoPagoTC > tender[0].amount)
								{
									NotificationService.addAlert('No puede generar un Pago con Tarjeta por un monto mayor al total de la compra', 'Validación').then(function () {
										// exit the plugin and cancel tender process
										deferred.reject();
										return;
									});
								}
								else//else de validacion de monto
								{
									var TipoProcesamiento = (tender[0].type == 11) ? angular.element('#tipoProcesamientoDb')[0].value : angular.element('#tipoProcesamientoCr')[0].value;
									if (TipoProcesamiento == "IntegradoDb" || TipoProcesamiento == "IntegradoCr") {
				
										//Verify that the tender amount is not zero
										if (parseFloat(tender[0].amount) == 0) {
											// Throw error if amount is zero
											//'Amount must be greater than 0', 'Missing Amount'// Untranslated values for the message
											NotificationService.addAlert('2400', '2401').then(function () {
												// exit the plugin and cancel tender process
												deferred.reject();
												return;
											});
										} else {
											ModelService.get('Document', documentParams).then(function (data) {
												// process credit card transaction without CED
												try {
													creditTransaction(MetodoPago);
												} catch (err) {
													$(".modal").remove();
													$(".modal-backdrop").remove();
													NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
				
												}
											});
										}
									} else {
										//valido si el tipo de procesamiento es manual para TDC
										if(TipoProcesamiento == "ManualCr"){
											var NroAutorizacion= angular.element('#creditAuth')[0].value;
											var NroTransaccion = angular.element('#card_number')[0].value;

											if (NroAutorizacion != "" &&  NroTransaccion !="")
											{
												var take = (tender[0].mode.toUpperCase() == 'TAKE');
												var path = take ? "payment" : "refund";
												var newTender = ModelService.create('Tender'); // create new tender object
												var currentDate = new Date();
												if (take) {
													newTender.taken = parseFloat(tender[0].amount);
												} else {
													newTender.given = parseFloat(tender[0].amount);
												}
												var strcreditType = angular.element('#creditType')[0].value.split(':')[1];
												newTender.document_sid = DocumentPersistedData.DocumentInformation.Sid; // set tender document sid                   
												newTender.creditAuth = angular.element('#creditAuth')[0].value; // set authorization code based on return authcode 
												newTender.authorization_code = angular.element('#creditAuth')[0].value;
												//newTender.eftdata0 = "1" + "~" + 0 + "~" + angular.element('#customCardNumber')[0].value + "~" + strcreditType + "~" + angular.element('#customCardNumberQuote')[0].value + "~~" + angular.element('#creditAuth')[0].value + "~" + tender[0].amount + "~~~" + currentDate.getDate() + "~" + currentDate.getHours() + currentDate.getMinutes() + currentDate.getSeconds() + "~~" + strcreditType + "~";;
												newTender.eftdata0 = "1" + "~" + 0 + "~0000~" + strcreditType + "~1~~" + angular.element('#creditAuth')[0].value + "~" + tender[0].amount + "~~~" + currentDate.getDate() + "~" + currentDate.getHours() + currentDate.getMinutes() + currentDate.getSeconds() + "~~" + strcreditType + "~";
												var tipoSeleccionado = angular.element("#manualTipoTarjeta").val();
												var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();

												



												if( angular.element('#creditType')[0].selectedOptions[0].innerText == "YAPE_NIUBIZ" ||  angular.element('#creditType')[0].selectedOptions[0].innerText == "PLIN_NIUBIZ"){
													newTender.card_type_name = MetodoPago;
													newTender.tender_name = MetodoPago;
													newTender.tender_type = 2;
												}else{
													if(tipoSeleccionado == "ManualTipoCr"){
													newTender.eftdata3 = "Tarjeta de Crédito";
													newTender.tender_name = tipoNombreSeleccionado;
													newTender.tender_type = 2;

													}else{
						
														newTender.eftdata3 = "Tarjeta de Débito";
														newTender.tender_name = tipoNombreSeleccionado;
														newTender.tender_type = 11;
													}
													newTender.card_type_name = tipoNombreSeleccionado;
												}
												
												
												//newTender.tender_name = strcreditType;
												//newTender.tender_name = MetodoPago;
												newTender.creditType = strcreditType;
												//newTender.card_number = angular.element('#customCardNumber')[0].value;
												newTender.card_number = NroTransaccion;
												//newTender.card_type_name = CreditCardTypes.getPrismPrintName(strcreditType);
												//newTender.card_type_name = MetodoPago;
												newTender.eftdata19 = angular.element('#creditAuth')[0].value;
												newTender.eftdata1 = "Pago manual";
												newTender.eftdata2 = tipoNombreSeleccionado;
												newTender.eftdata4 = "0";

												

					
												ModelService.get('Document', documentParams).then(function (data) {
													document = data[0];
													document.addTender(newTender).then(function () { //add the tender to the document
														ModelService.get('Document', documentParams)
															.then(function (data) {
																document = data[0];
																// Reload page to show added tenders
																if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																	scope.updateDocument(true);
																} else {
																	$state.go($state.current, {}, {
																		reload: true
																	})
																}
															}, function (error) {
																NotificationService.addAlert("Cod. 006. " + error, 'Validación');
															});
													}, function (error) {
														NotificationService.addAlert("Cod. 007. " + error, 'Validación');
													});
												}, function (error) {
													NotificationService.addAlert("Cod. 008. " + error, 'Validación');
												});
					
												//lblResultadoTarjeta = "1" + "~" + strTipoVenta + "~" + txtNumeroTarjeta + "~" + cbTipoTarjeta + "~" + txtCantidadCuotas + "~" + txtMontoCuota + "~" + txtNumeroAutorizacion + "~" + txtMonto + "~~~" + strFecha + "~" + strHora + "~~" + cbTipoTarjeta + "~";
										}
										else
										{
											NotificationService.addAlert("Falta completar el Nro de Autorización y/o Código Transacción", 'Validación');
										}
									}
										else if (TipoProcesamiento == "ReenvioCr") {
											ModelService.get('Document', documentParams).then(function (data) {
												var newTender = ModelService.create('Tender');
												var myTenderType = tender[0].type;
												console.log("consulta ref : " + data[0].custom8);
												NotificationService.ajaxLoader($translate.instant('Consultando'), $translate.instant('P-T'));
												var reqSettings = {
													url: "/api-arpis/Api.php?url=sendConsultaAProxy",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: {
														"referencia": data[0].custom8 ,
													},
													headers: {
														"accept": "application/json; charset=utf-8;",
														"Access-Control-Allow-Origin": "*"
													}
												};
												$http(reqSettings).then(function (response) {
													try {
														console.log(response);
														var payment = angular.fromJson(response.data);
														if(payment.estado == "ok"){
															var jsonRespuesta = angular.fromJson(payment.msg);
		
															let flag_auth = 0;
															DocumentPersistedData.DocumentInformation.Tenders.Taken.forEach(element => {
																if(!jsonRespuesta.error){
																	if(jsonRespuesta.authorization_code == element.authorization_code){
																		flag_auth = 1;
																	}
																}
															});
															
		
															if(jsonRespuesta.error || flag_auth == 1){
																if(flag_auth == 1){
																	NotificationService.addAlert("Venta ya registrada", "Error");
																}else{
																	NotificationService.addAlert(jsonRespuesta.echoed_value, "Error de Redeban");
																}
																
																$(".modal").remove();
																$(".modal-backdrop").remove();
															}else{
																//if (true /*payment.code && payment.OverallResult !== 'Failure' && response.status !== 501*/) {
																	if (jsonRespuesta.datatarjeta.split('~')[1] == 0 || jsonRespuesta.datatarjeta.split('~')[1] != 0/*Cambiar despues payment.invc_sid == DocumentPersistedData.DocumentInformation.Sid*/) {
																		if(jsonRespuesta.card_type_name.length > 30){
																			jsonRespuesta.card_type_name = jsonRespuesta.card_type_name.substring(0, 30);
																		}
																		
																		ref_auth = jsonRespuesta.authorization_code;
																		newTender.taken = parseFloat(jsonRespuesta.monto.trim());
																		newTender.document_sid = document.sid; // set tender document sid                   
																		newTender.creditAuth = jsonRespuesta.c_auth; // Apro set authorization code based on return authcode 
																		newTender.authorization_code = jsonRespuesta.authorization_code; //Ref
																		newTender.eftdata0 = jsonRespuesta.datatarjeta; //
																		//newTender.tender_type = ((payment.datatarjeta.split('~')[1] == 0) ? 2 : 2);
																		newTender.tender_type = tender[0].type;
																		//newTender.tender_name = MetodoPago
																		var actualTenderName;
																		try{
																			if(jsonRespuesta.app_label){
																				actualTenderName = jsonRespuesta.app_label;
																			}
																		}catch(err){
																			actualTenderName = jsonRespuesta.card_type.toString();
																			console.log(err);
																		}
																		if (myTenderType == 2) {
																			//newTender.tender_name = payment.datatarjeta.split('~')[13];
																			/*switch (payment.datatarjeta.split('~')[13]) {
																				case 'VI':
																					newTender.tender_name = 'Visa';
																					break;
																				case 'AX':
																					newTender.tender_name = 'AmEx';
																					break;
																				case 'DC':
																					newTender.tender_name = 'Diners';
																					break;
																				default:
																					newTender.tender_name = payment.datatarjeta.split('~')[13];
																					break;
																			}*/
																			newTender.eftdatabscust = jsonRespuesta.string_cliente;
																			newTender.eftdatabsmer =  jsonRespuesta.string_tienda;
								
																			newTender.eftdata1 = jsonRespuesta.datatarjeta.split('~')[4];
																			newTender.eftdata2 = jsonRespuesta.datatarjeta.split('~')[3];
																			newTender.creditType = jsonRespuesta.datatarjeta.split('~')[13];
																			//newTender.card_type_name = payment.datatarjeta.split('~')[3];
																			//newTender.card_type_name = MetodoPago;
																			newTender.eftdata3 = jsonRespuesta.datatarjeta.split('~')[2]; //ultimos 4 digitos de la tarjeta
																		} else {
																			//newTender.tender_name = "Debit";
																			//newTender.card_type_name = MetodoPago;
																			newTender.eftdata2 = "Debito";
																			newTender.eftdata3 = jsonRespuesta.datatarjeta.split('~')[12]; //ultimos 3 digitos de la cuenta
																		}
																		newTender.eftdata1 = jsonRespuesta.card_type_name;
																		newTender.eftdata2 = actualTenderName;
																		newTender.card_type_name = jsonRespuesta.card_type;
																		newTender.tender_name = actualTenderName;
																		ModelService.get('Document', documentParams).then(function (data) {
																			document = data[0];
																			$(".modal").remove();
																			$(".modal-backdrop").remove();
																			document.addTender(newTender).then(function () { //add the tender to the document
																				ModelService.get('Document', documentParams)
																					.then(function (data) {
																						document = data[0];
																						// Reload page to show added tenders
																						if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																							scope.updateDocument(true);
																						} else {
																							$state.go($state.current, {}, {
																								reload: true
																							})
																						}
																					}, function (error) {
																						NotificationService.addAlert("Cod. 005. " + error, 'Validación');
																					});
																			}, function (error) {
																				NotificationService.addAlert("Cod. 004. " + error, 'Validación');
																			});
																		}, function (error) {
																			NotificationService.addAlert("Cod. 003. " + error, 'Validación');
																		});
																	}
																	$(".modal").remove();
																	$(".modal-backdrop").remove();
																/*} else {
																	if (payment.OverallResult == 'Failure' && payment.CardPAN) {
																		printDeclinedReceipt(payment);
																	} else {
																		if (!payment.code) {
																			NotificationService.addAlert("No se obtuvo respuesta. Cod. 002", 'Validación');
																		} else {
																			console.log(payment.errormsg);
																			if (payment.errorcode || response.statusText) { // if there is actual error text, show that otherwise show generic error
																				NotificationService.addAlert(payment.exterrormsg, 'Validación');
																			} else {
																				NotificationService.addAlert('5283', 'Validación');
																			}
																		}
																	}
																	ShopperDisplay.Redraw();
																	$(".modal").remove();
																	$(".modal-backdrop").remove();
																}*/
															}
														}
														
														
													} catch (err) {
														$(".modal").remove();
														$(".modal-backdrop").remove();
														NotificationService.addAlert('Un error ha ocurrido en el proceso de registro del pago:' + err.message, 'Validación');
												
													}
											});
											
										
										}, function (response) {
											console.log(response);
											$(".modal").remove();
											$(".modal-backdrop").remove();
											if (response.ErrorCode || response.ErrorText) { // if there is actual error text, show that otherwise show generic error
												NotificationService.addAlert(response.ErrorText, 'Validación');
											} else {
												NotificationService.addAlert('5283', 'Validación');
												
											}
											ShopperDisplay.Redraw(); // redraw shopper display
										});
									}}}
										
							} else {//si es give
								var flagsDev = ["07"];
								if(!flagsDev.includes(scope.document.pos_flag1.substring(0,2))){
									NotificationService.addAlert('Solo pude usar la opción Devolución Casa Matriz o Efectivo como método de pago', 'Validación').then(function () {
										// exit the plugin and cancel tender process
										return;
									});
									deferred.reject()
								}

								var tenderData = "";
								function checkMedioDePago(){
									getDocumentoRef().then(function(data){
										

										if(data == "0" || data == "" || data == null){
											console.log("No se encontro sid de referencia");
											//showCoordenadas();
											realizarDevolucion();
										}else{
											//Obtiene el tender
											var reqSettings = {
												url: "/api-arpis/Api.php?url=getDocumentoHQ",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: {
													"sid": data,
												},
												headers: {
													"accept": "application/json; charset=utf-8;",
													"Access-Control-Allow-Origin": "*"
												}
											};
								
											$http(reqSettings).then(function(response){

												console.log("Respuesta HQ");
												console.log(response);
												var mismoTipo = false;
												try{
													if(response.data.estado == "error"){
														realizarDevolucion()
													}
												}catch(err){
													deferred.resolve();
												}
												response.data.forEach(venta =>{
													console.log(venta.TENDER_TYPE);
													var tenderInt;

													try{
														tenderInt = parseInt(venta.TENDER_TYPE, 10);
													}catch(err){
														tenderInt = venta.TENDER_TYPE;
													}
												
													if(tenderInt == 2 || tenderInt == 11){
														tenderData += venta.TENDER_TYPE + "|";
														mismoTipo = true;
													}
												});
												
												if(mismoTipo){
													realizarDevolucion();
												}else{
													//showCoordenadas();
													realizarDevolucion();
												}
										
											});
												
										}
									});
								}
								
								function getDocumentoRef(){
									return ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
										console.log("data");
										console.log(data);	
										//Obtiene el sid de referencia
										try{
											if(data[0].ref_sale_sid == ""){
												data[0].ref_sale_sid = InvcSidService.getInvcSid();
												data[0].save();
												InvcSidService.clear();
											}

											var sidDocumentoDev = data[0].ref_sale_sid;
											return sidDocumentoDev;
										}catch(err){
											return "0";   
										}            
									});
								}
								function showCoordenadas(){
									var modalOptions = {
										closeButtonText : 'Volver',
										actionButtonText : 'Continuar (coordenadas)',
										bodyText : 'Metodos de pago requiere coordenadas',
										headerText : "Validar"					
									};
								
									modalService.showModal({}, modalOptions).then(function (confirm) {
										if(confirm == "Si"){
											return true;
										}else{
											return false;
										}
									}).then(function(continuar){
										if(continuar){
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
											ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function (result) 
											{ 
												console.log("Resultado de coordenadas");
												console.log(result);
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
													return alertService.showModal({}, modalOptions)
														.then(function (result) {
															seguirDev = false;
														});
												}else{
													if(result == 'No'){
														seguirDev = false;
													}else{
														ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
															var reqUploadSettings = {
																url: "/api-arpis/Api.php?url=getCoordenadas",
																method: "POST",
																dataType: "json",
																contentType: 'application/json',
																params: {
																	"json": result,
																	"tienda": data[0].store_number,
																	"opcion": "COORD_TARJETA_NC",
																},
															headers: {
																	"accept": "application/json; charset=utf-8;"
																}
															}; 
															$http(reqUploadSettings).then(function (responseUpload) {
																var respuesta = responseUpload.data;
																if (respuesta.estado == "error") {
																	realizarDevolucion();
																}else{
																	if(respuesta[0].ESTADO != "1"){
																		var modalOptions555 = {
																		closeButtonText: 'Cerrar',
																		headerText: 'Error',
																		bodyText1: 'Las coordenadas ingresadas no son validas',
																		bodyText2: ''
																		};
																		setTimeout(function () { waitingDialog.hide(); }, 0);
																		alertService.showModal({}, modalOptions555)
																		.then(function (result) {
																			deferred.reject()
																		});
																	}else{
																		realizarDevolucion();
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
														
														});
													}	
												}
											});
										}
									});
								}
								
								function realizarDevolucion(){
									//Seguir con la devolución
									var seleccion = angular.element("#tipoProcesamientoCr")[0].value
								
									console.log("Seleccion :", seleccion)
									//console.log("Este es el scope");
									//var scopeManual = angular.element('[ng-show="thisTransactionTender.card_type_name"]');
									//console.log(scopeManual);
									//angular.element('#creditType')[0].value = "AMEX"
									//console.log();
								
									if(seleccion == "ManualCr"){
										//NotificationService.addAlert("No se puede hacer una devolución manual con tarjeta", "Error");

										if(angular.element('#creditType')[0].selectedOptions[0].innerText == "Tarjetas Bancarias"){
										
											if(angular.element('#tipoProcesamientoCr')[0].value == "ManualCr"){
												var tipoNombreSeleccionado = angular.element("#manualNombreTipoTarjeta").val();
												console.log("1");

												tenderData += angular.element("#manualNombreTipoTarjetaIntegrado").val();;
												scope.tender.creditType = tenderData;

												var newTender = ModelService.create('Tender'); // create new tender object
												newTender.given = parseFloat(TenderInfo.amount);
												newTender.eftdata2 = tipoNombreSeleccionado;  
												newTender.document_sid = document.sid; // set tender document sid       
												
												if(angular.element('#manualTipoTarjeta')[0].selectedOptions[0].innerText == "Tarjeta de Crédito" ){
													newTender.eftdata3 = "Tarjeta de Débito";
													newTender.tender_type = 11; 
												}else{
													newTender.eftdata3 = "Tarjeta de Crédito";
													newTender.tender_type = 2;
												}
												newTender.tender_name = tipoNombreSeleccionado;	
												newTender.card_type_name = tipoNombreSeleccionado;
												
												//newTender.creditType = payment.datatarjeta.split('~')[13];
										
									
												ModelService.get('Document', documentParams).then(function (data) {
													document = data[0];
									
													document.addTender(newTender).then(function () {
														ModelService.get('Document', documentParams)
															.then(function (data) {
																document = data[0];
																// Reload page to show added tenders
																if ((document.due_amt == 0) && (sessionInfo.preferences.automatically_print_update_balanced_document) == 'true') {
																	scope.updateDocument(true);
																} else {
																	$state.go($state.current, {}, {
																		reload: true
																	})
																}
															}, function (error) {
																NotificationService.addAlert("Cod. 005. " + error, 'Validación');
															});
													}, function (error) {
														NotificationService.addAlert("Cod. 004. " + error, 'Validación');
													});
									
												}, function (error) {
													NotificationService.addAlert("Cod. 003. " + error, 'Validación');
												});
											}
										}else{
											deferred.resolve();
										}

									}else{
										var documentSid = DocumentPersistedData.DocumentInformation.Sid;
										var thisDocument;
										ModelService.get('Document',{sid:documentSid,cols:'*,item.*,coupon.*,discount.*'}).then(function(data){
											thisDocument = data[0];
											console.log("Primero");
											console.log(thisDocument);
											var documentSidRef =  thisDocument.ref_sale_sid
											ModelService.get('Document',{sid:documentSidRef,cols:'*,tender.*'}).then(async function(data){
												thisDocument= data[0];

												var reqValidate = {
													url: "/api-tekappy/Api.php?url=getDatosTenderRef",
													method: "POST",
													dataType: "json",
													params: {"sid": thisDocument.sid,
														},
													headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
												}

												var respuesta = await $http(reqValidate);
												if (!Array.isArray(respuesta.data) || respuesta.data.length !== 1 || !/^IZIPAY:(604|840)$/.test(respuesta.data[0].EFTDATA1 || '')) {
                                                    NotificationService.addAlert('La anulación automática requiere un único pago IZIPAY identificado. Revise los pagos de la venta original.', 'IZIPAY');
                                                    deferred.reject(); return;
                                                }
                                                var originalPayment = respuesta.data[0];
                                                montoRefund = originalPayment.AMOUNT;
                                                numRef = originalPayment.EFTDATA12;
                                                console.log(respuesta);

												if(numRef){
													var TenderInfo = ExternalDataService.scope.tender
													//LLamado de anulacion 
													var reqSettings = {
														url: "/api-tekappy/Api.php?url=getIzipayCancelPayment",
														method: "POST",
														dataType: "json",
														params: {
																"monto": montoRefund,
																"vouNo": String(numRef),
                                    "moneda": originalPayment.EFTDATA1.split(':')[1],
                                    "request_id": IzipayPrism.requestId('void-' + originalPayment.TENDER_SID)
														},
														headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
													};
												

													IzipayPrism.cancelWithPinpad($uibModal, $http, reqSettings).then(function (response) {
														var payment = angular.fromJson(response.data);
                                    IzipayPrism.handleCancelResult('void-' + originalPayment.TENDER_SID, payment);

														if(payment.estado == "ok"){
															IzipayPrism.printVoucher(payment.msg);
                                    deferred.resolve();
														}else{
															if (!payment.msg) {
																NotificationService.addAlert("No se obtuvo respuesta. Cod. 002", 'Validación');
															} else {
																console.log(payment.msg);
																NotificationService.addAlert(payment.msg, 'Validación');
															}
															deferred.reject()
														}
														
													}, function () {
                                NotificationService.addAlert('Resultado de anulación indeterminado. Verifique el terminal antes de reintentar.', 'IZIPAY');
                                deferred.reject();
                            });
												}else{
													NotificationService.addAlert('No se encontro el código de referencia del pago', 'Validación');
													deferred.reject()
												}
														
												
					
												
												
									
											})
										});
									}
									
								}
								
								var reqSettings = {
									url: "/api-arpis/Api.php?url=getConfiguracion",
									method: "POST",
									dataType: "json",
									contentType: 'application/json',
									params: {
										"opc": "ACTIVAR_DEVOLUCIONES",
									},
									headers: {
										"accept": "application/json; charset=utf-8;",
										"Access-Control-Allow-Origin": "*"
									}
								};
								$http(reqSettings).then(function (response) {
									try{
										var respuesta = response.data[0].ACTIVO;
										if(respuesta == 1){
											showCoordenadas();
										}else{
											realizarDevolucion();
										}
									}catch(err)
									{
										realizarDevolucion();
									}
									
								});

							}
						}
					}

				}
				else
				{
					NotificationService.addAlert('El metodo de pago seleccionado ' + MetodoPago + " no esta en la lista permitida.", 'Validación');
					deferred.reject();
				}
				
			} else {


				if (!blnContinue || tender[0].type < 0) {
					NotificationService.addAlert('Por favor, revise la configuración de los campos requeridos para el medio de pago o contacte a soporte', 'Validación');

				} else {
					var codigosTipoDocumento = ["07"];
					if(tender[0].mode.toUpperCase() == 'GIVE' && codigosTipoDocumento.includes(scope.document.pos_flag1.substring(0,2))) {//si s give
						
						function showCoordenadas2(){
							var modalOptions = {
								closeButtonText : 'Volver',
								actionButtonText : 'Continuar (coordenadas)',
								bodyText : 'Devolución con efectivo',
								headerText : "Validar"					
							};
						
							modalService.showModal({}, modalOptions).then(function (confirm) {
								if(confirm == "Si"){
									return true;
								}else{
									return false;
								}
							}).then(function(continuar){
								if(continuar){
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
									ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function (result) 
									{ 
										console.log("Resultado de coordenadas");
										console.log(result);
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
											return alertService.showModal({}, modalOptions)
												.then(function (result) {
													seguirDev = false;
												});
										}else{
											if(result == 'No'){
												seguirDev = false;
											}else{
												ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid,cols:'*'}).then(function(data){
													var reqUploadSettings = {
														url: "/api-arpis/Api.php?url=getCoordenadasComun",
														method: "POST",
														dataType: "json",
														contentType: 'application/json',
														params: {
															"json": result,
															"tienda": data[0].store_number,
															"opcion": "DEVEFECTIVO",
														},
													headers: {
															"accept": "application/json; charset=utf-8;"
														}
													}; 
													$http(reqUploadSettings).then(function (responseUpload) {
														var respuesta = responseUpload.data;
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
																deferred.reject()
															});
														}else{
															if(respuesta[0].ESTADO != "1"){
																var modalOptions555 = {
																closeButtonText: 'Cerrar',
																headerText: 'Error',
																bodyText1: 'Las coordenadas ingresadas no son validas',
																bodyText2: ''
																};
																setTimeout(function () { waitingDialog.hide(); }, 0);
																alertService.showModal({}, modalOptions555)
																.then(function (result) {
																	//deferred.resolve();
																	deferred.reject();
																});
															}else{
																deferred.resolve();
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
												
												});
											}	
										}
									});
								}
							});
						}

						try{
							//Busqueda del documento local
							ModelService.get('Document',{sid:DocumentPersistedData.DocumentInformation.Sid, cols:'*'}).then(function(data){
								console.log(DocumentPersistedData);
								if(data[0].ref_sale_sid != ""){
									ModelService.get('Document',{ sid: data[0].ref_sale_sid }).then(function(dataRef){
										if(dataRef.length > 0){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": dataRef[0].custom0 + dataRef[0].custom1 + dataRef[0].custom2 + dataRef[0].custom3, 
													"doc_ref": dataRef[0].tracking_number, 
													"fecha_ref": dataRef[0].custom7,
													"tipo_ref": dataRef[0].custom4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
										}else{
											//Busqueda del documento HQ
									var reqDocRef = {
										url: "/api-arpis/Api.php?url=getDocumentoRefConRef",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: { 
											"sid": data[0].ref_sale_sid,
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										},
										headers: { 
											"accept":"text/json; charset=ISO-8859-1;", 
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										}
									};
			
									$http(reqDocRef).then(function(response){
										var responseData = response.data;
										var jsonCredentials = angular.fromJson(responseData);
			
										if(responseData.estado !== 'ok'){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
													"doc_ref": jsonCredentials[0].TRACKING_NO, 
													"fecha_ref": jsonCredentials[0].CUSTOM7,
													"tipo_ref": jsonCredentials[0].CUSTOM4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
											
							
											// Realización de la solicitud
											$http(reqFact).then(function(data) {
												console.log(data);
											});
										}else{
											//Seteo de valores de rpro9
											try{
												var reqRpro9 = {
													url: "/api-arpis/Api.php?url=updateNcFact",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: { 
														"cufe_ref": sessionStorage.getItem("cufe_ref"), 
														"doc_ref": sessionStorage.getItem("doc_ref"), 
														"fecha_ref": sessionStorage.getItem("fecha_ref"),
														"tipo_ref": "",
														"sid": DocumentPersistedData.DocumentInformation.Sid,
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													},
													headers: { 
														"accept":"text/json; charset=ISO-8859-1;", 
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													}
												};
												
								
												// Realización de la solicitud
												$http(reqRpro9).then(function(data) {
													console.log(data);
													
												});
				
											}catch(err){
												console.log(err);
											}
										}
									});
										}

										
										
						
										// Realización de la solicitud
										$http(reqFact).then(function(data) {
											console.log(data);
										});
									})
								}else{
									//Busqueda del documento HQ
									var reqDocRef = {
										url: "/api-arpis/Api.php?url=getDocumentoRef",
										method: "POST",
										dataType: "json",
										contentType: 'application/json',
										params: { 
											"sid": DocumentPersistedData.DocumentInformation.Sid,
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										},
										headers: { 
											"accept":"text/json; charset=ISO-8859-1;", 
											"auth-session":sessionStorage.getItem("PRISMAUTH")
										}
									};
			
									$http(reqDocRef).then(function(response){
										var responseData = response.data;
										var jsonCredentials = angular.fromJson(responseData);
			
										if(responseData.estado !== 'ok'){
											var reqFact = {
												url: "/api-arpis/Api.php?url=updateNcFact",
												method: "POST",
												dataType: "json",
												contentType: 'application/json',
												params: { 
													"cufe_ref": jsonCredentials[0].CUSTOM0 + jsonCredentials[0].CUSTOM1 + jsonCredentials[0].CUSTOM2 + jsonCredentials[0].CUSTOM3, 
													"doc_ref": jsonCredentials[0].TRACKING_NO, 
													"fecha_ref": jsonCredentials[0].CUSTOM7,
													"tipo_ref": jsonCredentials[0].CUSTOM4,
													"sid": DocumentPersistedData.DocumentInformation.Sid,
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												},
												headers: { 
													"accept":"text/json; charset=ISO-8859-1;", 
													"auth-session":sessionStorage.getItem("PRISMAUTH")
												}
											};
											
							
											// Realización de la solicitud
											$http(reqFact).then(function(data) {
												console.log(data);
											});
										}else{
											//Seteo de valores de rpro9
											try{
												var reqRpro9 = {
													url: "/api-arpis/Api.php?url=updateNcFact",
													method: "POST",
													dataType: "json",
													contentType: 'application/json',
													params: { 
														"cufe_ref": sessionStorage.getItem("cufe_ref"), 
														"doc_ref": sessionStorage.getItem("doc_ref"), 
														"fecha_ref": sessionStorage.getItem("fecha_ref"),
														"tipo_ref": "",
														"sid": DocumentPersistedData.DocumentInformation.Sid,
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													},
													headers: { 
														"accept":"text/json; charset=ISO-8859-1;", 
														"auth-session":sessionStorage.getItem("PRISMAUTH")
													}
												};
												
								
												// Realización de la solicitud
												$http(reqRpro9).then(function(data) {
													console.log(data);
													
												});
				
											}catch(err){
												console.log(err);
											}
										}
									});
								}
							});
							
						}catch(err){
							console.log(err);
						}
						
						var reqSettings = {
							url: "/api-arpis/Api.php?url=getConfiguracion",
							method: "POST",
							dataType: "json",
							contentType: 'application/json',
							params: {
								"opc": "ACTIVAR_DEVOLUCIONES",
							},
							headers: {
								"accept": "application/json; charset=utf-8;",
								"Access-Control-Allow-Origin": "*"
							}
						};
						$http(reqSettings).then(function (response) {
							try{
								var respuesta = response.data[0].ACTIVO;
								if(respuesta == 1){
									showCoordenadas2();
								}else{
									deferred.resolve();
								}

								//LLenado de fecha y folio en documento de NC
							}catch(err){
								deferred.resolve();
							}
							
						});
						
						
						

					}else{
						deferred.resolve();
					}
					
					
					
					
				}
			}
		
		/*
		checkWebClientVersionAndRefreshIfNeeded(
			$http,
			$q,
			$timeout,
			NotificationService,
			modalService
		).then(function (didRefresh) {

			if (didRefresh) {
			deferred.reject();   // corta el flujo porque se va a recargar
			return;
			}

			return continueNormalFlow(); // importante

		}).catch(function (err) {

			console.log('Version check error:', err);
			deferred.resolve(); // NO bloquear el pago

		});*/

        return deferred.promise;
    	
	
}
		
		 
);

ButtonHooksManager.addHandler(['before_posTenderVoidPayment', 'before_posTenderVoidChange'],
    function ($http, $uibModal, $rootScope, HookEvent, $q, DocumentPersistedData, ModelService,
        $translate, ResourceNotificationService, NotificationService, Toast, Transaction, $stateParams, modalppTBConfirmService, ExternalDataService, $state) {
		console.log("Entrando");
		//Obtiene info de la sesion actual
        $rootScope.sessionInfo;

        $http({ method: 'GET', url: '/v1/rest/session' }).then(function(response){
            const responseSession = response.data;
        
            $rootScope.sessionInfo = responseSession[0];
            
			console.log("rootScope: ", $rootScope.sessionInfo)
                    
        })
		
        console.log("HANDLER - Refund");
        var deferred = $q.defer();
        $rootScope.hookEvent = HookEvent;
        //to access the button access the target property of HookEvent
        var activatingButton = $rootScope.hookEvent.target;
        scope = ExternalDataService.scope;
        var documentParams = {
            sid: DocumentPersistedData.DocumentInformation.Sid,
            cols: '*'
        };
		
		
        function SolicitarTBConfirm(scope, $q, esManual) {
            var deferredPP = $q.defer();
            var promisePP = deferredPP.promise;

            if (esManual) {
                var modalOptions = {
                    closeButtonText: 'Cancelar',
                    actionButtonText: 'Continuar',
                    headerText: 'Solicitud de Tipo de Procesamiento de la anulación'
                };
				
				let idTender = HookEvent.target.id.replace(/voidTakeTender/, "");
				let authCode = DocumentPersistedData.DocumentInformation.Tenders.Taken[idTender].authorization_code;

                modalppTBConfirmService.showModal({}, modalOptions, $http , DocumentPersistedData.DocumentInformation.Sid, authCode, ResourceNotificationService, NotificationService)
                    .then(function (resultContinuar) {
                        arrResultContinuar = resultContinuar.split(';');
                        if (arrResultContinuar[0] == "Si") {
                            var tipoProcesamientoAn = arrResultContinuar[1];
                            if (tipoProcesamientoAn == "IntegradoAn") {
								console.log("Le di a guardar");
                                tipoProcesamientoAn = tipoProcesamientoAn + "~" + arrResultContinuar[2];
                            }
                            deferredPP.resolve(tipoProcesamientoAn);
                        } else {
                            deferredPP.reject("No");
                        }
                    })
                    .catch(function (error) {
                        deferredPP.reject(error);
                    });
            } else {
                deferredPP.resolve("IntegradoAn");
            }
            return promisePP;
        }


        ModelService.get('Tender', {
            document_sid: Transaction.Document.active.sid ? Transaction.Document.active.sid : $stateParams.document_sid,
            cols: '*',
            filter: (activatingButton.id.indexOf('voidTakeTender') > -1) ? '(taken,ne,0)' : '(given,ne,0)'
        }).then(function (data) {
			
            var id = activatingButton.id.substring(14);
            var tender = data[id];
            
			console.log("Tender : ", data);
            if($rootScope.sessionInfo?.employeename === 'SYSADMIN' && ['UDF6', 'UDF7'].includes(tender.tender_name) ){
                deferred.resolve();
            }else if (
                activatingButton.id.indexOf('voidGiveTender') > -1 &&
                tender.given > 0 &&
                (tender.tender_type === 2 ||
                    tender.tender_type === 11) && (tender.tender_name != "Devolucion Casa Matriz")
            ) {
                /*Toast.Warning('2920', 'La Anulación de Transbank no puede ser eliminada');
                deferred.reject();
				*/
				deferred.resolve();
            }else if (
                (tender.tender_type === 2 ||
                tender.tender_type === 11) && 
				(tender.tender_name == "Tarjeta Mercado Pago" ||
				tender.tender_name == "YAPE_IZIPAY" ||
				tender.tender_name == "PLIN_IZIPAY" ||
				tender.tender_name == "Giftcard" ||
				tender.tender_name == "Puntos Vida BBVA" ||
				tender.tender_name == "Millas Benefit IBK" ||
				tender.tender_name == "Scotia Puntos" ||
				tender.tender_name == "Muestras" ||
				tender.tender_name == "Qore Loyalty BCP" ||
				tender.tender_name == "PowerPay"
				) 
            ) {
				deferred.resolve();
			} else if (
                tender.tender_type === 2 ||
                tender.tender_type === 11
            ) {
				if (tender.eftdata0.length > 0) {
					let idTender = HookEvent.target.id.replace(/voidTakeTender/, "");
					var actualTender =  DocumentPersistedData.DocumentInformation.Tenders.Taken[idTender]
					if (!/^IZIPAY:(604|840)$/.test(actualTender.eftdata1 || '')) {
                        NotificationService.addAlert('Este pago no está identificado como IZIPAY. Anúlelo con su proveedor original.', 'IZIPAY');
                        deferred.reject(); return;
                    }
                    numRef = actualTender.eftdata12;
					montoRefund = actualTender.amount;

					if(!numRef){
                        NotificationService.addAlert("No existe referencia del pago para anular en IZIPAY.", "IZIPAY");
                        deferred.reject();
					}else{
						var TenderInfo = ExternalDataService.scope.tender
						//LLamado de anulacion 
						var reqSettings = {
							url: "/api-tekappy/Api.php?url=getIzipayCancelPayment",
							method: "POST",
							dataType: "json",
							params: {
									"monto": montoRefund,
									"vouNo": String(numRef),
                                    "moneda": actualTender.eftdata1.split(':')[1],
                                    "request_id": IzipayPrism.requestId('void-' + actualTender.sid)
							},
							headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
						};
					

						IzipayPrism.cancelWithPinpad($uibModal, $http, reqSettings).then(function (response) {
							var payment = angular.fromJson(response.data);
                                    IzipayPrism.handleCancelResult('void-' + actualTender.sid, payment);

							if(payment.estado == "ok"){
								IzipayPrism.printVoucher(payment.msg);
                                    deferred.resolve();
							}else{
								if (!payment.msg) {
									NotificationService.addAlert("No se obtuvo respuesta. Cod. 002", 'Validación');
								} else {
									console.log(payment.msg);
									NotificationService.addAlert(payment.msg, 'Validación');
								}
								deferred.reject()
							}
							
						}, function () {
                                NotificationService.addAlert('Resultado de anulación indeterminado. Verifique el terminal antes de reintentar.', 'IZIPAY');
                                deferred.reject();
                            });
					}

				}else{
					deferred.resolve();
				}
							
            }else{
				console.log("ANULAR EFECTIVO");
				console.log(scope);
				var continuar_anulacion = true;

				if(scope.givenTenders.length > 0 && scope.tenderMode == 'Take' && activatingButton.id.indexOf('voidGiveTender') < 0){

					scope.givenTenders.forEach(t =>{

						if(t.tender_name == 'Efectivo'){
							continuar_anulacion = false;
							ResourceNotificationService.showError($translate.instant('Validación'), 'Favor anular los vueltos antes de anular el pago.');
						}
						
					})
					
				}
				if(continuar_anulacion){
					deferred.resolve()
				}else{
					deferred.reject();
				}
			} 
        });

        //return the deferred promise
        return deferred.promise;
    });