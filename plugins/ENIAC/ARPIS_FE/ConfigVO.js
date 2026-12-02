/**/
ButtonHooksManager.addHandler(
    ["before_navPosTransactionPrint"],
    function(
        $q,
        $uibModal,
        SharedData,
        ModelService,
        ModelService2,
        NotificationService,
        ExternalDataService,
        $http,
        Toast,
        VouControlMain,
        Toast,
        SlipControlMain,
        modalService,
        $log,
        ModalSolicitudCoordenadasService,
        alertService,
        md5
    ) {
        console.log("llamada a login");
        console.log(this);
        var deferred = $q.defer();

        deferred.resolve();

        return deferred.promise;
    }
);

/*
 * V1.1
 * ButtonHook corre antes de Print/Update del voucher
 * Procesa las devoluciones de los voucher
 * Envia DTE 52 (Guia de despacho electronica) a ARPIS
 */

ButtonHooksManager.addHandler(
    ["before_recvUpdateOnly", "before_recvPrintUpdate"],
    async function(
        $q,
        $uibModal,
        SharedData,
        ModelService,
        ModelService2,
        NotificationService,
        ExternalDataService,
        $http,
        Toast,
        VouControlMain,
        Toast,
        SlipControlMain,
        modalService,
        $log,
        ModalSolicitudCoordenadasService,
        alertService
    ) {
        var DocType = "";
        var deferred = $q.defer();
        var sharedData = SharedData;

        var logear = false;

        var reqSettingsConfiguracion = {
            url: "/api-arpis/Api.php?url=getConfiguracion",
            method: "POST",
            dataType: "json",
            contentType: "application/json",
            params: {
                opc: "LOG_FULL",
            },
            headers: {
                accept: "application/json; charset=utf-8;",
                "Access-Control-Allow-Origin": "*",
            },
        };
        const response = await $http(reqSettingsConfiguracion);
        var respuesta = response.data[0].ACTIVO;
        const respuestaValor = response.data[0].VALOR;

        if (respuesta == 1){
            logear = true;
        }
                 
        scope = ExternalDataService.scope;
        console.log(sharedData);
        console.log(scope);

        function loggear(nombre, mensaje, sid, logear) {
            if (!logear) return;

            var reqSettings = {
                url: "/api-tekappy/Api.php?url=getEscribeLog",
                method: "POST",
                data: {
                    nombre: nombre,
                    mensaje: mensaje,
                    sid: sid
                },
                headers: {
                    "Content-Type": "application/json"
                }
            };

            return $http(reqSettings);
        }

        loggear("DEVyREC_log", "########################### INICIANDO FLUJO DE VALIDACIÓN DE VOUCHER #############################" ,sharedData.receiving.voucher.info.sid, logear);

        loggear("DEVyREC_log", "Entrando a validación..." ,sharedData.receiving.voucher.info.sid, logear);        
		// Voucher return
		// Si es una devolucion se valida que proveedor es y se solicitan coordenadas para generarla
        if (sharedData.receiving.voucher.info.voutype == 1) {

            var continuarDevolucion = function(scope, DocType, deferred, sharedData) {
                VouControlMain.CheckIfDocHaveMaxItem(
                        sharedData.receiving.voucher.info.sid,
                        "I"
                    )
                    .then(function(resultado) {
                        if (resultado == false || sharedData.receiving.voucher.info.vendcode == 'CD') {
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                            deferred.resolve();
                            Toast.Success("ASN generado Exitosamente ");
                        } else {
                            console.log("Maximo numero de lineas");
                            Toast.Error(
                                "Validacion",
                                "Se ha exedido el maximo numero de lineas en el documento. Elimine las que estan de más para poder procesar. (" + sharedData.receiving.voucher.recvitem.length + ")"
                            );
                            //deferred.resolve();
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                            deferred.reject();
                        }
                    })
                    .catch(function(err) {
                        console.log(err);
                        Toast.Error("Error", "Error:" + err);
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                        deferred.reject();
                    });
            }

            var coordenadas = function(scope, DocType, deferred, sharedData) {
                console.log("coordenadas 1");
                var arrLetras = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
                var arrNum = ['1', '2', '3', '4', '5'];
                letra1 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero1 = arrNum[Math.floor(Math.random() * arrNum.length)];
                letra2 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero2 = arrNum[Math.floor(Math.random() * arrNum.length)];
                letra3 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero3 = arrNum[Math.floor(Math.random() * arrNum.length)];

                var modalOptions = {
                    closeButtonText: 'Cancelar',
                    headerText: 'Coordenadas',
                    actionButtonText: 'Continuar',
                    bodyText1: 'Favor ingresar coordenadas de autorización',
                    C1: letra1 + numero1,
                    C2: letra2 + numero2,
                    C3: letra3 + numero3
                };
                setTimeout(function() {
                    waitingDialog.hide();
                }, 0);
                ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function(result) {
                    if (result == 'Error') {
                        var modalOptions = {
                            closeButtonText: 'Cerrar',
                            headerText: 'Error',
                            bodyText1: 'Las coordenadas ingresadas no son validas.',
                            bodyText2: ''
                        };
                        $(".modal").remove();
                        $(".modal-backdrop").remove();
                        setTimeout(function() {
                            waitingDialog.hide();
                        }, 0);
                        alertService.showModal({}, modalOptions)
                            .then(function(result) {
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                deferred.reject();
                            });

                    } else {
                        if (result == 'No') {
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                            deferred.reject();
                        } else {

                            var opcCoord = "ASN";
                            if (sharedData.receiving.voucher.info.vendcode == 'ST') {
                                opcCoord = "DEV_ST"
                            }

                            var reqUploadSettings = {
                                url: "/api-arpis/Api.php?url=getCoordenadas",
                                method: "POST",
                                dataType: "json",
                                contentType: 'application/json',
                                params: {
                                    "json": result,
                                    "tienda": sharedData.receiving.voucher.info.storeno,
                                    "opcion": opcCoord,
                                },
                                headers: {
                                    "accept": "application/json; charset=utf-8;"
                                }
                            };
                            $http(reqUploadSettings).then(function(responseUpload) {
                                var respuesta = responseUpload.data;
                                console.log(respuesta);
                                if (respuesta.estado == "error") {
                                    var modalOptions555 = {
                                        closeButtonText: 'Cerrar',
                                        headerText: 'Error',
                                        bodyText1: 'Error: ' + respuesta.msg,
                                        bodyText2: ''
                                    };
                                    setTimeout(function() {
                                        waitingDialog.hide();
                                    }, 0);
                                    alertService.showModal({}, modalOptions555)
                                        .then(function(result) {
                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                            deferred.reject();
                                        });
                                } else {
                                    if (respuesta[0].ESTADO == "0") {
                                        var modalOptions555 = {
                                            closeButtonText: 'Cerrar',
                                            headerText: 'Error',
                                            bodyText1: 'Las coordenadas ingresadas no son validas',
                                            bodyText2: ''
                                        };
                                        setTimeout(function() {
                                            waitingDialog.hide();
                                        }, 0);
                                        alertService.showModal({}, modalOptions555)
                                            .then(function(result) {
                                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                                deferred.reject();
                                            });
                                    } else {
                                        console.log("estamos OK");

                                        //Se modifica campo hist_discount_reason5 para casos en tabla document			
                                        //Se formatean coordenadas a enviar. Formato {"A1":"1","B2":"2","C3":"3"} pasa a "A1:1,B2:2,C3:3"
                                        const jsonCoordString = result;
                                        const parsedCoordObject = JSON.parse(jsonCoordString);
                            
                                        const formatedCoords = Object.entries(parsedCoordObject)
                                        .map(([key, value]) => `${key}:${value}`)
                                        .join(',');
                            
                                        console.log(formatedCoords); // Output: "A1:1,B2:2,C3:3"

                                        var reqUploadSettings = {
                                            url: "/api-arpis/Api.php?url=putResponsableCoordenadas",
                                            method: "POST",
                                            dataType: "json",
                                            contentType: 'application/json',
                                            params: {
                                            "sid": sharedData.receiving.voucher.info.sid,
                                            "tienda": sharedData.receiving.voucher.info.storeno,
                                            "id_accion": respuesta[0].ID_ACCION,
                                            "id_usuario": respuesta[0].ID_USUARIO,
                                            "nombre_usuario_tarjeta": respuesta[0].NOMBRE_USUARIO_TARJETA,
                                            "coordenadas": formatedCoords
                                            },
                                            headers: {
                                            "accept": "application/json; charset=utf-8;"
                                            }
                                        }; 
                            
                                        $http(reqUploadSettings)


                                        continuarDevolucion(scope, DocType, deferred, sharedData);
                                    }
                                }
                            }, function(error) {
                                var modalOptions555 = {
                                    closeButtonText: 'Cerrar',
                                    headerText: 'Error',
                                    bodyText1: 'Error: No fue posible conectarse con servidor de validaciones',
                                    bodyText2: ''
                                };
                                setTimeout(function() {
                                    waitingDialog.hide();
                                }, 0);
                                alertService.showModal({}, modalOptions555)
                                    .then(function(result) {
                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                        deferred.reject();
                                    });

                            });

                        }
                    }
                });
            }


            var coordenadasDev = function(scope, DocType, deferred, sharedData, coordConfig, storenoTienda) {
                console.log("coordenadas DEV");
                console.log("storenoTienda", storenoTienda);

                var arrLetras = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
                var arrNum = ['1', '2', '3', '4', '5'];
                letra1 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero1 = arrNum[Math.floor(Math.random() * arrNum.length)];
                letra2 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero2 = arrNum[Math.floor(Math.random() * arrNum.length)];
                letra3 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                numero3 = arrNum[Math.floor(Math.random() * arrNum.length)];

                var modalOptions = {
                    closeButtonText: 'Cancelar',
                    headerText: 'Coordenadas',
                    actionButtonText: 'Continuar',
                    bodyText1: 'Favor ingresar coordenadas de autorización',
                    C1: letra1 + numero1,
                    C2: letra2 + numero2,
                    C3: letra3 + numero3
                };
                setTimeout(function() {
                    waitingDialog.hide();
                }, 0);
                ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function(result) {
                    if (result == 'Error') {
                        var modalOptions = {
                            closeButtonText: 'Cerrar',
                            headerText: 'Error',
                            bodyText1: 'Las coordenadas ingresadas no son validas.',
                            bodyText2: ''
                        };
                        $(".modal").remove();
                        $(".modal-backdrop").remove();
                        setTimeout(function() {
                            waitingDialog.hide();
                        }, 0);
                        alertService.showModal({}, modalOptions)
                            .then(function(result) {
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                deferred.reject();
                            });

                    } else {
                        if (result == 'No') {
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                            deferred.reject();
                        } else {
                            console.log("coordConfig = " + coordConfig);
                            console.log("storenoTienda = " + storenoTienda);
                            console.log(sharedData);
                            console.log(DocType);
                            console.log(scope);
                            var reqUploadSettings = {
                                url: "/api-arpis/Api.php?url=getCoordenadas",
                                method: "POST",
                                dataType: "json",
                                contentType: 'application/json',
                                params: {
                                    "json": result,
                                    "tienda": storenoTienda,
                                    "opcion": coordConfig,
                                },
                                headers: {
                                    "accept": "application/json; charset=utf-8;"
                                }
                            };
                            $http(reqUploadSettings).then(function(responseUpload) {
                                var respuesta = responseUpload.data;
                                console.log(respuesta);
                                if (respuesta.estado == "error") {
                                    var modalOptions555 = {
                                        closeButtonText: 'Cerrar',
                                        headerText: 'Error',
                                        bodyText1: 'Error: ' + respuesta.msg,
                                        bodyText2: ''
                                    };
                                    setTimeout(function() {
                                        waitingDialog.hide();
                                    }, 0);
                                    alertService.showModal({}, modalOptions555)
                                        .then(function(result) {
                                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                            deferred.reject();
                                        });
                                } else {
                                    if (respuesta[0].ESTADO == "0") {
                                        var modalOptions555 = {
                                            closeButtonText: 'Cerrar',
                                            headerText: 'Error',
                                            bodyText1: 'Las coordenadas ingresadas no son validas',
                                            bodyText2: ''
                                        };
                                        setTimeout(function() {
                                            waitingDialog.hide();
                                        }, 0);
                                        alertService.showModal({}, modalOptions555)
                                            .then(function(result) {
                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                deferred.reject();
                                            });
                                    } else {

                                        //Se modifica campo hist_discount_reason5 para casos en tabla document			
                                        //Se formatean coordenadas a enviar. Formato {"A1":"1","B2":"2","C3":"3"} pasa a "A1:1,B2:2,C3:3"
                                        const jsonCoordString = result;
                                        const parsedCoordObject = JSON.parse(jsonCoordString);
                            
                                        const formatedCoords = Object.entries(parsedCoordObject)
                                        .map(([key, value]) => `${key}:${value}`)
                                        .join(',');
                            
                                        console.log(formatedCoords); // Output: "A1:1,B2:2,C3:3"

                                        var reqUploadSettings = {
                                            url: "/api-arpis/Api.php?url=putResponsableCoordenadas",
                                            method: "POST",
                                            dataType: "json",
                                            contentType: 'application/json',
                                            params: {
                                            "sid": sharedData.receiving.voucher.info.sid,
                                            "tienda": sharedData.receiving.voucher.info.storeno,
                                            "id_accion": respuesta[0].ID_ACCION,
                                            "id_usuario": respuesta[0].ID_USUARIO,
                                            "nombre_usuario_tarjeta": respuesta[0].NOMBRE_USUARIO_TARJETA,
                                            "coordenadas": formatedCoords
                                            },
                                            headers: {
                                            "accept": "application/json; charset=utf-8;"
                                            }
                                        }; 
                            
                                        $http(reqUploadSettings)



                                        var reqSettings = {
                                            url: "/api-arpis/Api.php?url=getConfiguracionDatosCD",
                                            method: "POST",
                                            dataType: "json",
                                            contentType: 'application/json',
                                            headers: {
                                                "accept": "application/json; charset=utf-8;",
                                                "Access-Control-Allow-Origin": "*"
                                            }
                                        };
                                        $http(reqSettings).then(async function (response) {
                                            try{
                                                var respuesta = response.data;
                                                var direccionCD = '';
                                                var zipCD = '';
                                                var codigoCD = '';

                                                // Recorrer el array y asignar según NOMBRE_CONFIGURACION
                                                respuesta.forEach(function(item) {
                                                    switch(item.NOMBRE_CONFIGURACION) {
                                                        case 'CD_DIRECCION':
                                                            direccionCD = item.VALOR;
                                                            break;
                                                        case 'CD_ZIP':
                                                            zipCD = item.VALOR;
                                                            break;
                                                        case 'CD_CODIGO':
                                                            codigoCD = item.VALOR;
                                                            break;
                                                    }
                                                });

                                                var reqValidate = {
                                                    url: "/api-tekappy/Api.php?url=getFacturaSovosDevGD",
                                                    method: "POST",
                                                    dataType: "json",
                                                    params: {
                                                            "sid": sharedData.receiving.voucher.info.sid,
                                                            "cod_emisor": sharedData.receiving.voucher.info.origstoreudf5string,
                                                            "zip_emisor": sharedData.receiving.voucher.info.origzip,
                                                            "dir_emisor": sharedData.receiving.voucher.info.origaddress1,
                                                            "cod_receptor": codigoCD,
                                                            "zip_receptor": zipCD,
                                                            "dir_receptor": direccionCD,
                                                    },
                                                    headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
                                                };
                                            
                                                var respuesta = await $http(reqValidate);
                                                if(respuesta.data.estado == "error"){
                                                    Toast.Error("Error", respuesta.data.msg);
                                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                                    deferred.reject();
                                                }else{
                                                    Toast.Success('Transferencia generada exitosamente. Numero de Folio: ' + respuesta.data.folio)
                                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                                    deferred.resolve();
                                                }


                                            }catch(err)
                                            {
                                                console.log(err);
                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                deferred.reject();
                                            }
                                            
                                        });
                                        
                                        //continuarDevolucion(scope, DocType, deferred, sharedData);
                                    }
                                }
                            }, function(error) {
                                var modalOptions555 = {
                                    closeButtonText: 'Cerrar',
                                    headerText: 'Error',
                                    bodyText1: 'Error: No fue posible conectarse con servidor de validaciones',
                                    bodyText2: ''
                                };
                                setTimeout(function() {
                                    waitingDialog.hide();
                                }, 0);
                                alertService.showModal({}, modalOptions555)
                                    .then(function(result) {
                                        deferred.reject();
                                    });

                            });


                        }
                    }
                });
            }

            //Consulta de coordenadas para devoluciones
            var codProveedor = sharedData.receiving.voucher.info.vendcode;
            console.log(sharedData.receiving);

            var i = 0;
            var tieneQtyCero = false; 

            if (sharedData.receiving.voucher.recvitem.length > 0) {
                do {
                    if (sharedData.receiving.voucher.recvitem[i].qty <= 0) {
                        tieneQtyCero = true;
                    }
                    i++;
                } while (i < sharedData.receiving.voucher.recvitem.length);
            }

            if(!tieneQtyCero){
                if (codProveedor == 'CD') {
                    loggear("DEVyREC_log", "Entro a flujo devolución cd" ,sharedData.receiving.voucher.info.sid, logear);  
                    var coordConfig = "DEV_CD"
                    var reqSettings = {
                        url: "/api-arpis/Api.php?url=getConfiguracion",
                        method: "POST",
                        dataType: "json",
                        contentType: 'application/json',
                        params: {
                            "opc": "ACTIVAR_DEVOLUCION_CD",
                        },
                        headers: {
                            "accept": "application/json; charset=utf-8;",
                            "Access-Control-Allow-Origin": "*"
                        }
                    };
                    $http(reqSettings).then(function(response) {
                        var respuesta = response.data[0].ACTIVO;
                        if (respuesta == 1) {
                            coordenadasDev(scope, DocType, deferred, sharedData, coordConfig, sharedData.receiving.voucher.session.storenumber);
                        } else {
                            continuarDevolucion(scope, DocType, deferred, sharedData);
                        }
                    });


                } else {
                    if (codProveedor == 'RRHH') {
                        loggear("DEVyREC_log", "Entro a flujo devolución RRHH" ,sharedData.receiving.voucher.info.sid, logear);  
                        var coordConfig = "DEV_RRHH"
                        var reqSettings = {
                            url: "/api-arpis/Api.php?url=getConfiguracion",
                            method: "POST",
                            dataType: "json",
                            contentType: 'application/json',
                            params: {
                                "opc": "ACTIVAR_DEVOLUCION_RRHH",
                            },
                            headers: {
                                "accept": "application/json; charset=utf-8;",
                                "Access-Control-Allow-Origin": "*"
                            }
                        };
                        $http(reqSettings).then(function(response) {
                            var respuesta = response.data[0].ACTIVO;
                            if (respuesta == 1) {
                                coordenadasDev(scope, DocType, deferred, sharedData, coordConfig, sharedData.receiving.voucher.session.storenumber);
                            } else {
                                continuarDevolucion(scope, DocType, deferred, sharedData);
                            }
                        });


                    } else {
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                        loggear("DEVyREC_log", "Error, tipo de cod de proveedor no permitido" ,sharedData.receiving.voucher.info.sid, logear);  
                        deferred.reject();
                    }
                }
            }else{
                setTimeout(function () { waitingDialog.hide(); }, 0);
                loggear("DEVyREC_log", "Error validación devolución : No se pueden devolver items con cantidad menor o igual a 0" ,sharedData.receiving.voucher.info.sid, logear);   
                Toast.Error("Validación", "No se pueden devolver items con cantidad menor o igual a 0");
                deferred.reject();
            }
           

        } else {
            loggear("DEVyREC_log", "Entrando a flujo recepcion" ,sharedData.receiving.voucher.info.sid, logear);  
			//En el caso de las recepciones se valida si provienen desde el CD o desde otra tienda.
			//
            var infoRec = sharedData.receiving.voucher.recvitem;

            loggear("DEVyREC_log", "Info de recepción : " + JSON.stringify(infoRec)  ,sharedData.receiving.voucher.info.sid, logear);  

			/*en el caso de las recepciones se valida que el remito referenciado (siempre y cuando se ingrese)
			  sea diferente al remito actual (Tracking_no)	
			*/
            var remito_ref = sharedData.receiving.voucher.info.custom9;
            var continuar = true;
            if (remito_ref) {
                if (remito_ref == sharedData.receiving.voucher.info.trackingno) {
                    Toast.Error("Validación", "Remito de referencia debe ser distinto al remito actual");
                    continuar = false;
                    setTimeout(function () { waitingDialog.hide(); }, 0);
                    deferred.reject();
                } else {
					/*se ejecuta el API que se encarga de validar las condiciones 
					i.	Rechazar cuando ingresen el mismo remito que están recibiendo
					ii.	En caso de que se coloque un número de remito referencia distinto al actual, validará si existe ese remito para esa tienda
					iii. En caso de que se coloque un número de remito referencia distinto al actual, validará si el remito referenciado tuvo discrepancias
					iv.	En caso de que se coloque un número de remito referencia distinto al actual, validará si el remito referenciado ya fue referenciado con anterioridad 
					*/
                    var reqUploadSettings = {
                        url: "/api-arpis/Api.php?url=validarRemitoReferencia",
                        method: "POST",
                        dataType: "json",
                        contentType: 'application/json',
                        params: {
                            "vou_no_ref": remito_ref,
                            "store_sid": sharedData.receiving.voucher.info.storesid,
							"sid": sharedData.receiving.voucher.info.sid
                        },
                        headers: {
                            "accept": "application/json; charset=utf-8;"
                        }
                    };

                    var respuesta = await $http(reqUploadSettings);
                    var jsonResponse = angular.fromJson(respuesta.data)

                    if (jsonResponse.estado == "error") {
                        Toast.Error("Validación", jsonResponse.msg);
                        continuar = false;
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                        deferred.reject();
                    }
                }
            }
            console.log(remito_ref);

            var showNotification = false;
            if (continuar) {
                ModelService2.get("Receiving", {
                    sid: sharedData.receiving.voucher.info.sid,
                    cols: "sid,AsnNo,slipflag,StoreNo",
                }).then(async function(vouAsn) {
                    console.log(vouAsn[0]);

                    if (vouAsn[0].slipflag == 0) {
                        //VOUCHER DE ASN proveniente desde el CD
						loggear("DEVyREC_log", "Voucher proviene del CD" ,sharedData.receiving.voucher.info.sid, logear);  
                        if (vouAsn[0].asnno != null && vouAsn[0].asnno != "") {
                            //Para permitir solo recepcionar si viene de un ASN
                            var MensajeASN =
                                "¡Hay diferencias entre la cantidad original y la cantidad escaneada!<br>";
                            MensajeASN =
                                MensajeASN +
                                "Se dará entrada solo a lo escaneado si las unidades recibidas son igual a lo enviado.<br>";
                            MensajeASN =
                                MensajeASN +
                                "Si hay sobrantes, solo se recibirá las unidades originalmente enviadas. <br>";
                            MensajeASN =
                                MensajeASN +
                                " Las diferencias serán notificadas por correo para su regularización a través de otra guía.<br>";
                            MensajeASN =
                                MensajeASN +
                                " Si hay faltantes, se recibirá todo el producto enviado y se devolverá a CD lo que no fue escaneado.<br>";
                            MensajeASN =
                                MensajeASN +
                                " ¡ESTE PASO SOLICITARÁ COORDENADAS DEL ÁREA DE LOGÍSTICA!<br>";
                            MensajeASN =
                                MensajeASN +
                                "¿Desea continuar?. A continuación las discrepancias.<br><br>";
                            MensajeASN =
                                MensajeASN +
                                "<center><table border='1'><tr><tr><td align='center' style='background-color:black;color:white'>ALU</td><td align='center' style='background-color:black;color:white'>Enviado</td><td align='center' style='background-color:black;color:white'>Escaneado</td><td align='center' style='background-color:black;color:white'>Diferencia</td></tr>";

                            var modalOptions = {
                                closeButtonText: "NO",
                                actionButtonText: "SI",
                                bodyText: MensajeASN,
                                headerText: "Confirmar Recepcion de CD a Tienda",
                            };

                            var todasLinesEnCero = true;

                            var reqSettings = {
                                url: "/api-tekappy/Api.php?url=getVoucherItems",
                                method: "POST",
                                dataType: "json",
                                contentType: 'application/json',
                                params: {
                                "sid": sharedData.receiving.voucher.info.sid,
                                },
                                headers: {
                                "accept": "application/json; charset=utf-8;"
                                }
                            }; 
        
                            var response = await $http(reqSettings);
                            var arrItems = response.data

                            for (var i = 0; i < arrItems.length; i++) {
                                if (arrItems[i].QTY != arrItems[i].ORIG_QTY) {
                                    var intDiferencia = arrItems[i].QTY - arrItems[i].ORIG_QTY;
                                    modalOptions.bodyText =
                                        modalOptions.bodyText +
                                        " <tr><td >" +
                                        arrItems[i].ALU +
                                        "</td><td align='center'>" +
                                        arrItems[i].ORIG_QTY +
                                        "</td><td align='center'>" +
                                        arrItems[i].QTY +
                                        "</td><td align='center'>";
                                    if (intDiferencia > 0)
                                        modalOptions.bodyText =
                                        modalOptions.bodyText + "+ " + intDiferencia + "</td></tr>";
                                    else
                                        modalOptions.bodyText =
                                        modalOptions.bodyText +
                                        "- " +
                                        intDiferencia * -1 +
                                        "</td></tr>";
                                    showNotification = true;
                                }

                                if (arrItems[i].QTY != 0) {
                                    todasLinesEnCero = false;
                                }
                            }
                            modalOptions.bodyText =
                                modalOptions.bodyText + " </table></center>";

                            if (showNotification) {
                                //Consulta de configuracion
                                var reqSettings = {
                                    url: "/api-arpis/Api.php?url=logRecepcion",
                                    method: "POST",
                                    dataType: "json",
                                    contentType: 'application/json',
                                    params: {
                                        "condicion": "con_diferencias",
                                        "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] Se encontraron diferencias en la recepción.'
                                    },
                                    headers: {
                                        "accept": "application/json; charset=utf-8;",
                                        "Access-Control-Allow-Origin": "*"
                                    }
                                };
                                $http(reqSettings);


                                modalService.showModal({}, modalOptions).then(function(confirm) {

                                    var reqSettings = {
                                        url: "/api-arpis/Api.php?url=logRecepcion",
                                        method: "POST",
                                        dataType: "json",
                                        contentType: 'application/json',
                                        params: {
                                            "condicion": "con_diferencias",
                                            "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] Se encontraron diferencias en la recepción y se muestra el modal, opcion seleccionada: ' + confirm
                                        },
                                        headers: {
                                            "accept": "application/json; charset=utf-8;",
                                            "Access-Control-Allow-Origin": "*"
                                        }
                                    };
                                    $http(reqSettings);

                                    var coordenadas = function(scope, DocType, deferred, sharedData, coordConfig, storenoTienda) {
                                        console.log("coordenadas 2");

                                        var arrLetras = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
                                        var arrNum = ['1', '2', '3', '4', '5'];
                                        letra1 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                                        numero1 = arrNum[Math.floor(Math.random() * arrNum.length)];
                                        letra2 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                                        numero2 = arrNum[Math.floor(Math.random() * arrNum.length)];
                                        letra3 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                                        numero3 = arrNum[Math.floor(Math.random() * arrNum.length)];

                                        var modalOptions = {
                                            closeButtonText: 'Cancelar',
                                            headerText: 'Coordenadas',
                                            actionButtonText: 'Continuar',
                                            bodyText1: 'Favor ingresar coordenadas de autorización',
                                            C1: letra1 + numero1,
                                            C2: letra2 + numero2,
                                            C3: letra3 + numero3
                                        };
                                        setTimeout(function() {
                                            waitingDialog.hide();
                                        }, 0);
                                        ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function(result) {
                                            if (result == 'Error') {
                                                var modalOptions = {
                                                    closeButtonText: 'Cerrar',
                                                    headerText: 'Error',
                                                    bodyText1: 'Las coordenadas ingresadas no son validas.',
                                                    bodyText2: ''
                                                };
                                                $(".modal").remove();
                                                $(".modal-backdrop").remove();
                                                setTimeout(function() {
                                                    waitingDialog.hide();
                                                }, 0);
                                                alertService.showModal({}, modalOptions)
                                                    .then(function(result) {
                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                        deferred.reject();
                                                    });

                                            } else {
                                                if (result == 'No') {
                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                    deferred.reject();
                                                } else {
                                                    console.log("coordConfig = " + coordConfig);
                                                    console.log("storenoTienda = " + storenoTienda);
                                                    console.log(sharedData);
                                                    console.log(DocType);
                                                    console.log(scope);
                                                    var reqUploadSettings = {
                                                        url: "/api-arpis/Api.php?url=getCoordenadas",
                                                        method: "POST",
                                                        dataType: "json",
                                                        contentType: 'application/json',
                                                        params: {
                                                            "json": result,
                                                            "tienda": sharedData.receiving.voucher.info.storeno,
                                                            "opcion": coordConfig,
                                                        },
                                                        headers: {
                                                            "accept": "application/json; charset=utf-8;"
                                                        }
                                                    };
                                                    $http(reqUploadSettings).then(function(responseUpload) {
                                                        var respuesta = responseUpload.data;
                                                        console.log(respuesta);
                                                        if (respuesta.estado == "error") {
                                                            var modalOptions555 = {
                                                                closeButtonText: 'Cerrar',
                                                                headerText: 'Error',
                                                                bodyText1: 'Error: ' + respuesta.msg,
                                                                bodyText2: ''
                                                            };
                                                            setTimeout(function() {
                                                                waitingDialog.hide();
                                                            }, 0);
                                                            alertService.showModal({}, modalOptions555)
                                                                .then(function(result) {
                                                                    deferred.reject();
                                                                });
                                                        } else {
                                                            if (respuesta[0].ESTADO == "0") {
                                                                var modalOptions555 = {
                                                                    closeButtonText: 'Cerrar',
                                                                    headerText: 'Error',
                                                                    bodyText1: 'Las coordenadas ingresadas no son validas',
                                                                    bodyText2: ''
                                                                };
                                                                setTimeout(function() {
                                                                    waitingDialog.hide();
                                                                }, 0);
                                                                alertService.showModal({}, modalOptions555)
                                                                    .then(function(result) {
                                                                        deferred.reject();
                                                                    });
                                                            } else {
                                                                console.log("estamos OK");

                                                                //Se modifica campo hist_discount_reason5 para casos en tabla document			
                                                                //Se formatean coordenadas a enviar. Formato {"A1":"1","B2":"2","C3":"3"} pasa a "A1:1,B2:2,C3:3"
                                                                const jsonCoordString = result;
                                                                const parsedCoordObject = JSON.parse(jsonCoordString);
                                                    
                                                                const formatedCoords = Object.entries(parsedCoordObject)
                                                                .map(([key, value]) => `${key}:${value}`)
                                                                .join(',');
                                                    
                                                                console.log(formatedCoords); // Output: "A1:1,B2:2,C3:3"

                                                                var reqUploadSettings = {
                                                                    url: "/api-arpis/Api.php?url=putResponsableCoordenadas",
                                                                    method: "POST",
                                                                    dataType: "json",
                                                                    contentType: 'application/json',
                                                                    params: {
                                                                    "sid": sharedData.receiving.voucher.info.sid,
                                                                    "tienda": sharedData.receiving.voucher.info.storeno,
                                                                    "id_accion": respuesta[0].ID_ACCION,
                                                                    "id_usuario": respuesta[0].ID_USUARIO,
                                                                    "nombre_usuario_tarjeta": respuesta[0].NOMBRE_USUARIO_TARJETA,
                                                                    "coordenadas": formatedCoords
                                                                    },
                                                                    headers: {
                                                                    "accept": "application/json; charset=utf-8;"
                                                                    }
                                                                }; 
                                                    
                                                                $http(reqUploadSettings)



                                                                waitingDialog.show('CARGANDO... Favor no cerrar ni refrescar pantalla hasta que el proceso termine');
                                                                loggear("DEVyREC_log", "Generando transferencia ..." ,sharedData.receiving.voucher.info.sid, logear);  
                                                                //deferred.resolve();
                                                                //*******************CODIGO ENIAC**************************
                                                                ModelService2.get("Receiving", {
                                                                    sid: sharedData.receiving.voucher.info.sid,
                                                                    cols: "sid,rowversion,storeno,origstoreno,recvitem.*",
                                                                }).then(
                                                                    function(voucherDoc) {
                                                                        var vou = voucherDoc[0];
                                                                        loggear("DEVyREC_log", "Datos del voucher para el transpaso " + JSON.stringify(vou) ,sharedData.receiving.voucher.info.sid, logear);  
                                                                        var tipoTranpaso = "RECEPCION";
                                                                        if (vou.storeno != vou.origstoreno) {
                                                                            var tipoTranpaso = "TRANSFERENCIA";
                                                                        }
                                                                        var blnContinuar = true;
                                                                        var blnActualizacionTotal = false;
                                                                        var i = 0;
                                                                        var ResultArr = [];
                                                                        var TotalUpdateEnviados = 0;
                                                                        var TotalUpdateExitoso = 0;

                                                                        if (arrItems.length > 0) {
                                                                            var promiseArr = [];
                                                                            var itemsDevolverCD = [];
                                                                            do {
                                                                                //var ResultUpdateItem="";
                                                                                arrItems[i].ITEM_NOTE1 = arrItems[i].QTY;
                                                                                TotalUpdateEnviados = TotalUpdateEnviados + 1;

                                                                                //if (vou.recvitem[i].qty > vou.recvitem[i].origqty)
                                                                                if (arrItems[i].QTY != arrItems[i].ORIG_QTY) {
                                                                                    //Agregar items cuando se recepcionaron menos que lo enviado desde cd
                                                                                    loggear("DEVyREC_log", "cantidad es disntinta a la original sid : " + arrItems[i].SID + ", qty: " + arrItems[i].QTY + ",origqty: " + arrItems[i].ORIG_QTY ,sharedData.receiving.voucher.info.sid, logear);  
                                                                                    if(arrItems[i].QTY < arrItems[i].ORIG_QTY){
                                                                                        loggear("DEVyREC_log", "agregando items para el transpaso ya que se recepcionaron menos original" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                                        let itemDev = {
                                                                                            ...arrItems[i], // spread para copiar propiedades
                                                                                            QTY: parseInt(arrItems[i].ORIG_QTY) - parseInt(arrItems[i].QTY)
                                                                                        };
                                                                                        itemsDevolverCD.push(itemDev);
                                                                                    }

                                                                                    promiseArr.push(
                                                                                        VouControlMain.UpdateItem(
                                                                                            vou.sid,
                                                                                            arrItems[i],
                                                                                            tipoTranpaso
                                                                                        ).then(function(resultado) {
                                                                                            if (resultado == true) {
                                                                                                TotalUpdateExitoso = TotalUpdateExitoso + 1;
                                                                                                if (
                                                                                                    TotalUpdateEnviados == TotalUpdateExitoso
                                                                                                ) {
                                                                                                    //Logica para crear devolucion 
                                                                                                    if(itemsDevolverCD.length > 0){
                                                                                                        loggear("DEVyREC_log", "Entro a logica para crear devolución" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                                                        reqDevCD = {
                                                                                                            url: "/api-tekappy/Api.php?url=insertDevolucionCD",
                                                                                                            method: "POST",
                                                                                                            dataType: "json",
                                                                                                            contentType: "application/json; charset=UTF-8",  // importante
                                                                                                            data: JSON.stringify({
                                                                                                                store_sid: sharedData.receiving.voucher.info.storesid,
                                                                                                                controller_sid : sharedData.receiving.voucher.info.controllersid,
                                                                                                                items: itemsDevolverCD
                                                                                                            }),
                                                                                                            headers: {
                                                                                                                "accept": "text/json; charset=ISO-8859-1;",
                                                                                                                "auth-session": sessionStorage.getItem("PRISMAUTH")
                                                                                                            }
                                                                                                        };

                                                                                                        var requestLog = {
                                                                                                            url: reqDevCD.url,
                                                                                                            method: reqDevCD.method,
                                                                                                            params: reqDevCD.data
                                                                                                        };
                                                                                                    
                                                                                                        loggear("DEVyREC_log", "request de insertDevolucionCD : " +  JSON.stringify(requestLog, null, 2),sharedData.receiving.voucher.info.sid, logear); 
                                                                                                        
                                                                                                        $http(reqDevCD).then(function(response){
                                                                                                            if(response.data.estado == "success"){
                                                                                                                loggear("DEVyREC_log", "InsertDevolucionCD correcto. Validando si debe facturar... " ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                var sidDevCd = response.data.sid;
                                                                                                                var reqSettings = {
                                                                                                                    url: "/api-arpis/Api.php?url=getConfiguracion",
                                                                                                                    method: "POST",
                                                                                                                    dataType: "json",
                                                                                                                    contentType: 'application/json',
                                                                                                                    params: {
                                                                                                                        "opc": "ACTIVAR_FACT_DEV_CD",
                                                                                                                    },
                                                                                                                    headers: {
                                                                                                                        "accept": "application/json; charset=utf-8;",
                                                                                                                        "Access-Control-Allow-Origin": "*"
                                                                                                                    }
                                                                                                                };
                                                                                                                $http(reqSettings).then(function (response) {
                                                                                                                    var respuesta = response.data[0].ACTIVO;
                                                                                                                    if(respuesta == 1 || respuesta == "1"){
                                                                                                                        loggear("DEVyREC_log", "Procendiendo a Facturar... obteniendo datos del cd" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                //todo factura auto
                                                                                                                        var reqSettings = {
                                                                                                                            url: "/api-arpis/Api.php?url=getConfiguracionDatosCD",
                                                                                                                            method: "POST",
                                                                                                                            dataType: "json",
                                                                                                                            contentType: 'application/json',
                                                                                                                            headers: {
                                                                                                                                "accept": "application/json; charset=utf-8;",
                                                                                                                                "Access-Control-Allow-Origin": "*"
                                                                                                                            }
                                                                                                                        };
                                                                                                                        
                                                                                                                        $http(reqSettings).then(async function (response) {
                                                                                                                            try{
                                                                                                                                var respuesta = response.data;
                                                                                                                                var direccionCD = '';
                                                                                                                                var zipCD = '';
                                                                                                                                var codigoCD = '';

                                                                                                                                // Recorrer el array y asignar según NOMBRE_CONFIGURACION
                                                                                                                                respuesta.forEach(function(item) {
                                                                                                                                    switch(item.NOMBRE_CONFIGURACION) {
                                                                                                                                        case 'CD_DIRECCION':
                                                                                                                                            direccionCD = item.VALOR;
                                                                                                                                            break;
                                                                                                                                        case 'CD_ZIP':
                                                                                                                                            zipCD = item.VALOR;
                                                                                                                                            break;
                                                                                                                                        case 'CD_CODIGO':
                                                                                                                                            codigoCD = item.VALOR;
                                                                                                                                            break;
                                                                                                                                    }
                                                                                                                                });
                                                                                                                                loggear("DEVyREC_log", "Facturando..." ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                var reqValidate = {
                                                                                                                                    url: "/api-tekappy/Api.php?url=getFacturaSovosDevGD",
                                                                                                                                    method: "POST",
                                                                                                                                    dataType: "json",
                                                                                                                                    params: {
                                                                                                                                            "sid": sidDevCd,
                                                                                                                                            "cod_emisor": sharedData.receiving.voucher.info.origstoreudf5string,
                                                                                                                                            "zip_emisor": sharedData.receiving.voucher.info.origzip,
                                                                                                                                            "dir_emisor": sharedData.receiving.voucher.info.origaddress1,
                                                                                                                                            "cod_receptor": codigoCD,
                                                                                                                                            "zip_receptor": zipCD,
                                                                                                                                            "dir_receptor": direccionCD,
                                                                                                                                    },
                                                                                                                                    headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
                                                                                                                                };

                                                                                                                                var requestLog = {
                                                                                                                                    url: reqValidate.url,
                                                                                                                                    method: reqValidate.method,
                                                                                                                                    params: reqValidate.params
                                                                                                                                };
                                                                                                                            
                                                                                                                                loggear("DEVyREC_log", "request de getFacturaSovosDevGD : " +  JSON.stringify(requestLog, null, 2),sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                
                                                                                                                                var respuesta = await $http(reqValidate);
                                                                                                                                if(respuesta.data.estado == "error"){
                                                                                                                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                                                    loggear("DEVyREC_log", "Error en la facturación : " + respuesta.data.msg ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                    Toast.Error("Error", respuesta.data.msg);
                                                                                                                                    deferred.reject();
                                                                                                                                }else{
                                                                                                                                    loggear("DEVyREC_log", "Continuando al put del receiving" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                    $http.put(
                                                                                                                                        "/api/backoffice/receiving/" +
                                                                                                                                        sidDevCd,
                                                                                                                                        {
                                                                                                                                            data: [
                                                                                                                                                {
                                                                                                                                                approvbysid: sharedData.receiving.voucher.info.clerksid,
                                                                                                                                                approvdate: sharedData.receiving.voucher.info.modifieddatetime,
                                                                                                                                                approvstatus : 2,
                                                                                                                                                publishstatus: 2,
                                                                                                                                                status: 4,
                                                                                                                                                rowversion: 7  
                                                                                                                                                },
                                                                                                                                            ],
                                                                                                                                        },
                                                                    
                                                                                                                                    )
                                                                                                                                    loggear("DEVyREC_log", "Transferencia generada exitosamente. Numero de folio : " + respuesta.data.folio ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                    loggear("DEVyREC_log", "################################# FIN VALIDACIÓN DE VOUCHER ########################################" + respuesta.data.folio ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                    
                                                                                                                                    Toast.Success('Transferencia generada exitosamente. Numero de Folio: ' + respuesta.data.folio)
                                                                                                                                    Toast.Success(
                                                                                                                                        "Recepción procesada exitosamente"
                                                                                                                                    );
                                                                                                                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                                                    deferred.resolve(true); 
                                                                                                                                }


                                                                                                                            }catch(err)
                                                                                                                            {
                                                                                                                                loggear("DEVyREC_log", "Error . llego al catch #1" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                                console.log(err);
                                                                                                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                                                deferred.reject();
                                                                                                                            }
                                                                                                                            
                                                                                                                        });
                                                                                                                    }else{
                                                                                                                        loggear("DEVyREC_log", "Saltado flujo de facturación, Repeción procesada exitosamente" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                        Toast.Success(
                                                                                                                            "Recepción procesada exitosamente"
                                                                                                                        );
                                                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                                        deferred.resolve(true); 
                                                                                                                    }
                                                                                                                });



                                                                                                                
                                                                                                                                                                                            
                                                                                                            }else{
                                                                                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                                loggear("DEVyREC_log", "Error al insertar datos de transferencia" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                                deferred.reject();
                                                                                                            }
                                                                                                        })
                                                                                                    }else{
                                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                        loggear("DEVyREC_log", "No se encontraron items para transferir, finalizando" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                        Toast.Success(
                                                                                                            "Recepción procesada exitosamente"
                                                                                                        );
                                                                                                        deferred.resolve(true);
                                                                                                    }
                                                                                                }
                                                                                            } else {
                                                                                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                                loggear("DEVyREC_log", "Error 1: No se pudo procesar la Recepción por problemas en la actualización de los items" ,sharedData.receiving.voucher.info.sid, logear); 
                                                                                                Toast.Error(
                                                                                                    "Actualizacion",
                                                                                                    "Error 1: No se pudo procesar la Recepción por problemas en la actualización de los items"
                                                                                                );
                                                                                                deferred.reject();
                                                                                            }
                                                                                        })
                                                                                    );
                                                                                } else {
                                                                                    TotalUpdateExitoso = TotalUpdateExitoso + 1;
                                                                                    if (
                                                                                        vou.recvitem.length <= i + 1 &&
                                                                                        TotalUpdateEnviados == TotalUpdateExitoso
                                                                                    ) {
                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                         loggear("DEVyREC_log", "Recepcion procesada exitosamente (fuera del flujo de diferencias)" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                                        Toast.Success("Recepción procesada exitosamente");
                                                                                        deferred.resolve(true);
                                                                                    }
                                                                                }
                                                                                i = i + 1;

                                                                                if (vou.recvitem.length <= i) {
                                                                                    blnContinuar = false;
                                                                                }
                                                                            } while (blnContinuar == true);

                                                                            $q.all([promiseArr.promise]).then(function(
                                                                                ResultUpdateItem
                                                                            ) {
                                                                                return ResultUpdateItem;
                                                                            });
                                                                        } else {
                                                                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                             loggear("DEVyREC_log", "No se encontro ninguna linea de Recepción" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                            Toast.Error(
                                                                                "Consulta",
                                                                                "Error: No se encontro ninguna linea en la Recepción"
                                                                            );
                                                                            deferred.reject();
                                                                        }
                                                                    },
                                                                    function(error) {
                                                                         loggear("DEVyREC_log", "Error : " + error.statusTex ,sharedData.receiving.voucher.info.sid, logear);  
                                                                        Toast.Error("Consulta", "Error:" + error.statusTex);
                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                        deferred.reject();
                                                                    }
                                                                );

                                                                //*********************************************************


                                                            }
                                                        }
                                                    }, function(error) {
                                                         loggear("DEVyREC_log", "Error : No fue posible conectarse con servidor de validaciones" ,sharedData.receiving.voucher.info.sid, logear);  
                                                        var modalOptions555 = {
                                                            closeButtonText: 'Cerrar',
                                                            headerText: 'Error',
                                                            bodyText1: 'Error: No fue posible conectarse con servidor de validaciones',
                                                            bodyText2: ''
                                                        };
                                                        setTimeout(function() {
                                                            waitingDialog.hide();
                                                        }, 0);
                                                        alertService.showModal({}, modalOptions555)
                                                            .then(function(result) {
                                                                deferred.reject();
                                                            });

                                                    });

                                                }
                                            }
                                        });
                                    }


                                    if (confirm == "Si") {

                                        var coordConfig = "ASN";
										//para el caso de Argentina no se solictan coordenas ya que las diferencias se administran en un monitor
                                        console.log(sharedData);

                                        if (sharedData.receiving.voucher.origstoreno == sharedData.receiving.voucher.storeno) {
                                            console.log("Recepción desde cd");
                                            coordConfig = "ASN_DIF_CD";
                                        }


                                        coordenadas(scope, DocType, deferred, sharedData, coordConfig, sharedData.receiving.voucher.storeno);
										
										
										 //deferred.resolve();
                                         /*
											//*******************CODIGO ENIAC**************************
											ModelService2.get("Receiving", {
												sid: sharedData.receiving.voucher.info.sid,
												cols: "sid,rowversion,storeno,origstoreno,recvitem.*",
											}).then(
												function(voucherDoc) {
													var vou = voucherDoc[0];
													var tipoTranpaso = "RECEPCION";
													if (vou.storeno != vou.origstoreno) {
														var tipoTranpaso = "TRANSFERENCIA";
													}
													var blnContinuar = true;
													var blnActualizacionTotal = false;
													var i = 0;
													var ResultArr = [];
													var TotalUpdateEnviados = 0;
													var TotalUpdateExitoso = 0;

													if (vou.recvitem.length > 0) {
														var promiseArr = [];
														do {
															//var ResultUpdateItem="";
															vou.recvitem[i].itemnote1 = vou.recvitem[i].qty;
															TotalUpdateEnviados = TotalUpdateEnviados + 1;

															//if (vou.recvitem[i].qty > vou.recvitem[i].origqty)
															if (vou.recvitem[i].qty != vou.recvitem[i].origqty) {
																promiseArr.push(
																	VouControlMain.UpdateItem(
																		vou.sid,
																		vou.recvitem[i],
																		tipoTranpaso
																	).then(function(resultado) {
																		if (resultado == true) {
																			TotalUpdateExitoso = TotalUpdateExitoso + 1;
																			if (
																				TotalUpdateEnviados == TotalUpdateExitoso
																			) {
																				Toast.Success(
																					"Recepción procesada exitosamente"
																				);
																				deferred.resolve(true);
																			}
																		} else {
																			Toast.Error(
																				"Actualizacion",
																				"Error 1: No se pudo procesar la Recepción por problemas en la actualización de los items"
																			);
																			deferred.reject();
																		}
																	})
																);
															} else {
																TotalUpdateExitoso = TotalUpdateExitoso + 1;
																if (
																	vou.recvitem.length <= i + 1 &&
																	TotalUpdateEnviados == TotalUpdateExitoso
																) {
																	Toast.Success("Recepción procesada exitosamente");
																	deferred.resolve(true);
																}
															}
															i = i + 1;

															if (vou.recvitem.length <= i) {
																blnContinuar = false;
															}
														} while (blnContinuar == true);

														$q.all([promiseArr.promise]).then(function(
															ResultUpdateItem
														) {
															return ResultUpdateItem;
														});
													} else {
														Toast.Error(
															"Consulta",
															"Error: No se encontro ninguna linea en la Recepción"
														);
														deferred.reject();
													}
												},
												function(error) {
													Toast.Error("Consulta", "Error:" + error.statusTex);
													deferred.reject();
												}
											);
                                            */

                                    } else {
                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                        deferred.reject();
                                    }
                                });
                            } else {
                                loggear("DEVyREC_log", "No se encontraron diferencias" ,sharedData.receiving.voucher.info.sid, logear);  
                                //Consulta de configuracion
                                var reqSettings = {
                                    url: "/api-arpis/Api.php?url=logRecepcion",
                                    method: "POST",
                                    dataType: "json",
                                    contentType: 'application/json',
                                    params: {
                                        "condicion": "sin_diferencias",
                                        "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] No se encontraron diferencias en la recepción.'
                                    },
                                    headers: {
                                        "accept": "application/json; charset=utf-8;",
                                        "Access-Control-Allow-Origin": "*"
                                    }
                                };
                                $http(reqSettings);
                                setTimeout(function () { waitingDialog.hide(); }, 0);
                                Toast.Success("Recepción procesada exitosamente");
                                deferred.resolve();
                            }
                        } else {
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                            Toast.Error(
                                "Validación",
                                "Error: No puede generar una Recepción de mercancia sin un ASN asociado."
                            );
                            deferred.reject();
                        }
                    } else {
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                        loggear("DEVyREC_log", "Voucher proviene de una tienda" ,sharedData.receiving.voucher.info.sid, logear);  
                        //VOUCHER SLIP
                        var lstItemsToSLIP = "";

                        var MensajeSLIP =
                            "Hay diferencias  entre la cantidad enviada y la cantidad escaneada.<br>";
                        MensajeSLIP =
                            MensajeSLIP +
                            "Este voucher se recepcionará con el 100% de unidades enviadas y se generará una transferencia a la tienda Origen para sacar las unidades  que NO RECIBIERON de su inventario.<br>";
                        MensajeSLIP =
                            MensajeSLIP +
                            "Esta discrepancia en la recepción será notificada por correo para su regularización.<br>";
                        MensajeSLIP =
                            MensajeSLIP +
                            "¿Desea continuar?. A continuación las discrepancias:<br><br>";
                        MensajeSLIP =
                            MensajeSLIP +
                            "<center><table><tr><td align='center' style='background-color:black;color:white'>ALU</td><td align='center' style='background-color:black;color:white'>Enviado</td><td align='center' style='background-color:black;color:white'>Escaneado</td><td align='center' style='background-color:black;color:white'>Diferencia</td></tr>";

                        var modalOptions = {
                            closeButtonText: "NO",
                            actionButtonText: "SI",
                            bodyText: MensajeSLIP,
                            headerText: "Confirmar Recepcion de Transferencia entre Tienda",
                        };

                        var reqSettings = {
                            url: "/api-tekappy/Api.php?url=getVoucherItems",
                            method: "POST",
                            dataType: "json",
                            contentType: 'application/json',
                            params: {
                            "sid": sharedData.receiving.voucher.info.sid,
                            },
                            headers: {
                            "accept": "application/json; charset=utf-8;"
                            }
                        }; 
    
                        var response = await $http(reqSettings);
                        var arrItems = response.data

                        for (var i = 0; i < arrItems.length; i++) {
                            if (arrItems[i].QTY != arrItems[i].ORIG_QTY) {
                                var intDiferencia = arrItems[i].QTY - arrItems[i].ORIG_QTY;
                                modalOptions.bodyText =
                                    modalOptions.bodyText +
                                    " <tr><td >" +
                                    arrItems[i].ALU +
                                    "</td><td align='center'>" +
                                    arrItems[i].ORIG_QTY +
                                    "</td><td align='center'>" +
                                    arrItems[i].QTY +
                                    "</td><td align='center'>";
                                if (intDiferencia > 0)
                                    modalOptions.bodyText =
                                    modalOptions.bodyText + "+ " + intDiferencia + "</td></tr>";
                                else
                                    modalOptions.bodyText =
                                    modalOptions.bodyText +
                                    "- " +
                                    intDiferencia * -1 +
                                    "</td></tr>";

                                showNotification = true;

                                if (arrItems[i].QTY < arrItems[i].ORIG_QTY) {
                                    var cantidadItemsDevolver = arrItems[i].ORIG_QTY - arrItems[i].QTY;
                                    lstItemsToSLIP =
                                        lstItemsToSLIP +
                                        arrItems[i].SID +
                                        "|" +
                                        cantidadItemsDevolver +
                                        ";";
                                }
                            }
                        }
                        modalOptions.bodyText = modalOptions.bodyText + " </table></center>";
                        if (showNotification) {
                            loggear("DEVyREC_log", "Se encontraron diferencias " ,sharedData.receiving.voucher.info.sid, logear);  
                            //Consulta de configuracion
                            var reqSettings = {
                                url: "/api-arpis/Api.php?url=logRecepcion",
                                method: "POST",
                                dataType: "json",
                                contentType: 'application/json',
                                params: {
                                    "condicion": "con_diferencias",
                                    "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] Se encontraron diferencias en la recepción.'
                                },
                                headers: {
                                    "accept": "application/json; charset=utf-8;",
                                    "Access-Control-Allow-Origin": "*"
                                }
                            };
                            $http(reqSettings);



                            modalService.showModal({}, modalOptions).then(function(confirm) {
                                var reqSettings = {
                                    url: "/api-arpis/Api.php?url=logRecepcion",
                                    method: "POST",
                                    dataType: "json",
                                    contentType: 'application/json',
                                    params: {
                                        "condicion": "con_diferencias",
                                        "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] Se encontraron diferencias en la recepción y se muestra el modal, opcion seleccionada: ' + confirm
                                    },
                                    headers: {
                                        "accept": "application/json; charset=utf-8;",
                                        "Access-Control-Allow-Origin": "*"
                                    }
                                };
                                $http(reqSettings);


                                console.log(sharedData.receiving.voucher.info.vendcode);
                                if (confirm == "Si") {
                                    console.log("coordenadas 3");

                                    var coordenadas = function(scope, DocType, deferred, sharedData){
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
                                            setTimeout(function () { waitingDialog.hide(); }, 0);
                                            deferred.reject();
                                        }else{
                                            var reqUploadSettings = {
                                                url: "/api-arpis/Api.php?url=getCoordenadas",
                                                method: "POST",
                                                dataType: "json",
                                                contentType: 'application/json',
                                                params: {
                                                    "json": result,
                                                    "tienda": sharedData.receiving.voucher.info.storeno,
                                                    "opcion": "ASN",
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

                                                    //Se modifica campo hist_discount_reason5 para casos en tabla document			
                                                    //Se formatean coordenadas a enviar. Formato {"A1":"1","B2":"2","C3":"3"} pasa a "A1:1,B2:2,C3:3"
                                                    const jsonCoordString = result;
                                                    const parsedCoordObject = JSON.parse(jsonCoordString);
                                        
                                                    const formatedCoords = Object.entries(parsedCoordObject)
                                                    .map(([key, value]) => `${key}:${value}`)
                                                    .join(',');
                                        
                                                    console.log(formatedCoords); // Output: "A1:1,B2:2,C3:3"

                                                    var reqUploadSettings = {
                                                        url: "/api-arpis/Api.php?url=putResponsableCoordenadas",
                                                        method: "POST",
                                                        dataType: "json",
                                                        contentType: 'application/json',
                                                        params: {
                                                        "sid": sharedData.receiving.voucher.info.sid,
                                                        "tienda": sharedData.receiving.voucher.info.storeno,
                                                        "id_accion": respuesta[0].ID_ACCION,
                                                        "id_usuario": respuesta[0].ID_USUARIO,
                                                        "nombre_usuario_tarjeta": respuesta[0].NOMBRE_USUARIO_TARJETA,
                                                        "coordenadas": formatedCoords
                                                        },
                                                        headers: {
                                                        "accept": "application/json; charset=utf-8;"
                                                        }
                                                    }; 
                                        
                                                    $http(reqUploadSettings)

                                                    
                                                    //Continuar con recepción

                                                    waitingDialog.show(
                                                        "Generando Recepcion y Transferencia de retorno con Discrepancias"
                                                    );

                                                    ModelService2.get("Receiving", {
                                                        sid: sharedData.receiving.voucher.info.sid,
                                                        cols: "sid,rowversion,storeno,origstoreno,recvitem.*",
                                                    }).then(
                                                        function (voucherDoc) {
                                                            loggear("DEVyREC_log", "Entro a flujo de validación para la generacion de transferencia ..." ,sharedData.receiving.voucher.info.sid, logear);  
                                                            var vou = voucherDoc[0];
                                                            var blnContinuar = true;
                                                            var blnActualizacionTotal = false;
                                                            var i = 0;
                                                            var ResultArr = [];
                                                            var TotalUpdateEnviados = 0;
                                                            var TotalUpdateExitoso = 0;
                                                    
                                                            var tipoTranpaso = "RECEPCION";
                                                            if(vou.storeno != vou.origstoreno){
                                                                var tipoTranpaso = "TRANSFERENCIA";
                                                            }
                                        
                                                            if (arrItems.length > 0) {
                                                                var promiseArr = [];
                                                                do {
                                                                    //var ResultUpdateItem="";
                                                                    arrItems[i].ITEM_NOTE1 = arrItems[i].QTY;
                                                                    TotalUpdateEnviados = TotalUpdateEnviados + 1;
                                                                    console.log("recvitem-> qty", arrItems[i].QTY);
                                                                    console.log(
                                                                        "recvitem-> origqty",
                                                                        arrItems[i].ORIG_QTY
                                                                    );
                                                                    if (arrItems[i].QTY != arrItems[i].ORIG_QTY) {
                                                                        loggear("DEVyREC_log", "encontro una diferencia de cantidad" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                        //Varia de la Recepcion de ASN porque para Transferencias se debe recibir el 100% de lo enviado
                                                                        promiseArr.push(
                                                                        VouControlMain.UpdateItem(
                                                                            vou.sid,
                                                                            arrItems[i],
                                                                            tipoTranpaso
                                                                        ).then(function (resultado) {
                                                                            if (resultado == true) {
                                                                            TotalUpdateExitoso = TotalUpdateExitoso + 1;
                                                                            if (TotalUpdateEnviados == TotalUpdateExitoso) {
                                                                                if (lstItemsToSLIP != "") {
                                                                                lstItemsToSLIP = lstItemsToSLIP.substring(
                                                                                    0,
                                                                                    lstItemsToSLIP.length - 1
                                                                                );
                                                                                loggear("DEVyREC_log", "LLama a callcreateslip" ,sharedData.receiving.voucher.info.sid, logear);  
                                                                                var reqCreateSLIP = {
                                                                                    url: "/v1/rest/CALLCREATESLIP",
                                                                                    method: "POST",
                                                                                    dataType: "json",
                                                                                    data: {
                                                                                    ITEMS_TO_SLIP: lstItemsToSLIP,
                                                                                    STORE_SID:
                                                                                        sharedData.receiving.voucher.info
                                                                                        .storesid,
                                                                                    SBS_SID:
                                                                                        sharedData.receiving.voucher.info
                                                                                        .sbssid,
                                                                                    SLIP_STORE_SID:
                                                                                        sharedData.receiving.voucher.info
                                                                                        .slipstoresid,
                                                                                    TRACKING_NO:
                                                                                        sharedData.receiving.voucher.info
                                                                                        .trackingno,
                                                                                    },
                                                                                    headers: {
                                                                                    accept:
                                                                                        "text/json; charset=ISO-8859-1;",
                                                                                    "auth-session":
                                                                                        sessionStorage.getItem("PRISMAUTH"),
                                                                                    },
                                                                                };
                                            
                                                                                $log.log(
                                                                                    new Date().getHours() +
                                                                                    ":" +
                                                                                    new Date().getMinutes() +
                                                                                    ":" +
                                                                                    new Date().getSeconds() +
                                                                                    " - Enviando a Crear SLIP de DISCREPANCIA"
                                                                                );
                                            
                                                                                $http(reqCreateSLIP).then(
                                                                                    function (resCreateSLIP) {
                                                                                    if (resCreateSLIP.status == 200) {
                                                                                        var dataResponse = resCreateSLIP.data;
                                                                                        var respStatus = dataResponse
                                                                                        .split(String.fromCharCode(165))[0]
                                                                                        .split(":")[1];
                                                                                        if (respStatus == "0") {
                                                                                        setTimeout(function () {
                                                                                            waitingDialog.hide();
                                                                                        }, 0);
                                                                                        Toast.Success(
                                                                                            "Recepción procesada exitosamente"
                                                                                        );
                                                                                        deferred.resolve(true);
                                                                                        } else {
                                                                                        setTimeout(function () {
                                                                                            waitingDialog.hide();
                                                                                        }, 0);
                                                                                        var msgStatus = dataResponse
                                                                                            .split(
                                                                                            String.fromCharCode(165)
                                                                                            )[1]
                                                                                            .split(":")[1];
                                            
                                                                                        Toast.Error(
                                                                                            "No se pudo generar la transferencia de DISCREPANCIA.",
                                                                                            "Error: " +
                                                                                            respStatus +
                                                                                            ", Mensaje: " +
                                                                                            msgStatus
                                                                                        );
                                                                                        deferred.reject();
                                                                                        }
                                                                                    } else {
                                                                                        setTimeout(function () {
                                                                                        waitingDialog.hide();
                                                                                        }, 0);
                                                                                        
                                                                                        Toast.Error(
                                                                                        "Comunicación",
                                                                                        "Error de comunicación con el EniacProxyApp, No se pudo crear la Transferencia de la Discrepancia: Estatus. " +
                                                                                            resCreateSLIP.status +
                                                                                            ", " +
                                                                                            resCreateSLIP.statusText
                                                                                        );
                                                                                        deferred.reject();
                                                                                    }
                                                                                    },
                                                                                    function (errorLogin) {
                                                                                    setTimeout(function () {
                                                                                        waitingDialog.hide();
                                                                                    }, 0);
                                                                                    if (errorLogin.status == "555") {
                                                                                        //ERROR DEL PROXYAPP
                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                        Toast.Error(
                                                                                        "Comunicación",
                                                                                        "Error 555 de comunicación con el EniacProxyApp."
                                                                                        );
                                                                                        deferred.reject();
                                                                                    } else if (errorLogin.status == "501") {
                                                                                        //ERROR DEL PROXYAPP
                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                        Toast.Error(
                                                                                        "Comunicación",
                                                                                        " No hay comunicación con la aplicación EniacProxyApp. Por favor cierre el PRISM Proxy y la aplicación EniacProxyApp y vuelva a iniciar."
                                                                                        );
                                                                                        deferred.reject();
                                                                                    } else {
                                                                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                                                                        Toast.Error(
                                                                                        "Comunicación",
                                                                                        "ERROR: " + errorLogin.statusTex
                                                                                        );
                                                                                        deferred.reject();
                                                                                    }
                                                                                    }
                                                                                );
                                                                                } else {
                                                                                setTimeout(function () {
                                                                                    waitingDialog.hide();
                                                                                }, 0);
                                                                                Toast.Success(
                                                                                    "Recepción procesada exitosamente"
                                                                                );
                                                                                deferred.resolve(true);
                                                                                }
                                                                            }
                                                                            } else {
                                                                            setTimeout(function () {
                                                                                waitingDialog.hide();
                                                                            }, 0);
                                                                            Toast.Error(
                                                                                "Actualizacion",
                                                                                "Error 1: No se pudo procesar la Recepción por problemas en la actualización de los items"
                                                                            );
                                                                            deferred.reject();
                                                                            }
                                                                        })
                                                                        );
                                                                    } else {
                                                                        TotalUpdateExitoso = TotalUpdateExitoso + 1;
                                                                        if (
                                                                        vou.recvitem.length <= i + 1 &&
                                                                        TotalUpdateEnviados == TotalUpdateExitoso
                                                                        ) {
                                                                        setTimeout(function () {
                                                                            waitingDialog.hide();
                                                                        }, 0);
                                                                        Toast.Success("Recepción procesada exitosamente");
                                                                        deferred.resolve(true);
                                                                        }
                                                                    }
                                                                    i = i + 1;
                                            
                                                                    if (vou.recvitem.length <= i) {
                                                                        blnContinuar = false;
                                                                    }
                                                                } while (blnContinuar == true);
                                        
                                                                $q.all([promiseArr.promise]).then(function (
                                                                ResultUpdateItem
                                                                ) {
                                                                return ResultUpdateItem;
                                                                });
                                                            } else {
                                                                setTimeout(function () {
                                                                waitingDialog.hide();
                                                                }, 0);
                                                                Toast.Error(
                                                                "Consulta",
                                                                "Error: No se encontro ninguna linea en la Recepción"
                                                                );
                                                                deferred.reject();
                                                            }
                                                        },
                                                        function (error) {
                                                        setTimeout(function () {
                                                            waitingDialog.hide();
                                                        }, 0);
                                                        Toast.Error("Consulta", "Error:" + error.statusTex);
                                                        deferred.reject();
                                                        }
                                                    );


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

                                coordenadas(scope, DocType, deferred, sharedData);
				  


                                } else {
                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                    deferred.reject();
                                }
                            });
                        } else {
                            loggear("DEVyREC_log", "Sin diferencias ..." ,sharedData.receiving.voucher.info.sid, logear);  
                            //Consulta de configuracion
                            var reqSettings = {
                                url: "/api-arpis/Api.php?url=logRecepcion",
                                method: "POST",
                                dataType: "json",
                                contentType: 'application/json',
                                params: {
                                    "condicion": "sin_diferencias",
                                    "msg": '[Usuario:' + sharedData.receiving.voucher.session.employeename + '][tracking-no: ' + sharedData.receiving.voucher.info.trackingno + '] No se encontraron diferencias en la recepción.'
                                },
                                headers: {
                                    "accept": "application/json; charset=utf-8;",
                                    "Access-Control-Allow-Origin": "*"
                                }
                            };
                            $http(reqSettings);
                            setTimeout(function () { waitingDialog.hide(); }, 0);
                            Toast.Success("Recepción procesada exitosamente");
                            deferred.resolve();
                        }
                    }
                });
            }

        }
        

        return deferred.promise;
    }
);

ButtonHooksManager.addHandler(
    ["before_slipUpdateOnly", "before_slipPrintUpdate"],
    function(
        $q,
        $uibModal,
        TransferSlip,
        SharedData,
        ModelService,
        ModelService2,
        ExternalDataService,
        $http,
        Toast,
        SlipControlMain,
        ModalSolicitudCoordenadasService,
        alertService
    ) {
        var DocType = "";
        var deferred = $q.defer();
        var sharedData = SharedData;
        scope = ExternalDataService.scope;

        function updateVoucher(scope, $q, Folio, Comment2, status, TED) {
            var deferred = $q.defer();
            var promise = deferred.promise;

            ModelService.get("Receiving", {
                sid: sharedData.receiving.voucher.info.sid,
            }).then(
                function(voucherDoc) {
                    scope.document = voucherDoc[0];
                    if (Comment2 != "") scope.document.comment2 = Comment2;
                    if (Folio != "") {
                        scope.document.tracking_number = Folio;
                        scope.document.fiscal_document_number = Folio;
                    }
                    if (status != "") scope.document.status = status;
                    if (TED != "") scope.document.approvnotes = TED;
                    scope.document.save().then(function(data) {
                        deferred.resolve(true);
                    });
                },
                function() {
                    deferred.reject("");
                }
            );

            return promise;
        }

        console.log("Transfer slip :");
        console.log(sharedData);
        console.log(TransferSlip);
        console.log(TransferSlip.slip);
        // Transfer Slip
        //if (TransferSlip.slip.sid == "")//TEMPORAL
        if (TransferSlip.slip.sid != "") {
            //Validar si el From Store es Distinto al To Store
			console.log("el sid no es nulo");

            if (TransferSlip.slip.instoresid != TransferSlip.slip.outstoresid) {
				console.log("los codigos de tienda son diferentes");
                ModelService.get('Store', {
                    sid: TransferSlip.slip.instoresid,
                    cols: '*'
                }).then(async function(data) {
                    console.log(data);
					var requierenCoordenadas = ["MKT", "STC", "RHH"];
					 console.log("requierenCoordenadas",requierenCoordenadas);
					 console.log("data[0].store_code",data[0].store_code);
					 
					if (requierenCoordenadas.includes(data[0].store_code)){
						var opcionesMapeoPerTarjeta = {
											  "MKT": "TRA_MKT",
											  "STC": "TRA_STC",
											  "RHH": "TRA_RRHH"
											};

                        var coordenadas = function(scope, DocType, deferred, sharedData) {
                            console.log("coordenadas 1");
                            var arrLetras = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
                            var arrNum = ['1', '2', '3', '4', '5'];
                            letra1 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                            numero1 = arrNum[Math.floor(Math.random() * arrNum.length)];
                            letra2 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                            numero2 = arrNum[Math.floor(Math.random() * arrNum.length)];
                            letra3 = arrLetras[Math.floor(Math.random() * arrLetras.length)];
                            numero3 = arrNum[Math.floor(Math.random() * arrNum.length)];

                            var modalOptions = {
                                closeButtonText: 'Cancelar',
                                headerText: 'Coordenadas',
                                actionButtonText: 'Continuar',
                                bodyText1: 'Favor ingresar coordenadas de autorización',
                                C1: letra1 + numero1,
                                C2: letra2 + numero2,
                                C3: letra3 + numero3
                            };
                            setTimeout(function() {
                                waitingDialog.hide();
                            }, 0);
                            ModalSolicitudCoordenadasService.showModal({}, modalOptions).then(function(result) {
                                if (result == 'Error') {
                                    var modalOptions = {
                                        closeButtonText: 'Cerrar',
                                        headerText: 'Error',
                                        bodyText1: 'Las coordenadas ingresadas no son validas.',
                                        bodyText2: ''
                                    };
                                    $(".modal").remove();
                                    $(".modal-backdrop").remove();
                                    setTimeout(function() {
                                        waitingDialog.hide();
                                    }, 0);
                                    alertService.showModal({}, modalOptions)
                                        .then(function(result) {
                                            deferred.reject();
                                        });

                                } else {
                                    if (result == 'No') {
                                        deferred.reject();
                                    } else {
                                        var reqUploadSettings = {
                                            url: "/api-arpis/Api.php?url=getCoordenadas",
                                            method: "POST",
                                            dataType: "json",
                                            contentType: 'application/json',
                                            params: {
                                                "json": result,
                                                "tienda": TransferSlip.slip.origstoreno,
                                                "opcion": opcionesMapeoPerTarjeta[data[0].store_code],
                                            },
                                            headers: {
                                                "accept": "application/json; charset=utf-8;"
                                            }
                                        };
                                        $http(reqUploadSettings).then(function(responseUpload) {
                                            var respuesta = responseUpload.data;
                                            console.log(respuesta);
                                            if (respuesta.estado == "error") {
                                                var modalOptions555 = {
                                                    closeButtonText: 'Cerrar',
                                                    headerText: 'Error',
                                                    bodyText1: 'Error: ' + respuesta.msg,
                                                    bodyText2: ''
                                                };
                                                setTimeout(function() {
                                                    waitingDialog.hide();
                                                }, 0);
                                                alertService.showModal({}, modalOptions555)
                                                    .then(function(result) {
                                                        deferred.reject();
                                                    });
                                            } else {
                                                if (respuesta[0].ESTADO == "0") {
                                                    var modalOptions555 = {
                                                        closeButtonText: 'Cerrar',
                                                        headerText: 'Error',
                                                        bodyText1: 'Las coordenadas ingresadas no son validas',
                                                        bodyText2: ''
                                                    };
                                                    setTimeout(function() {
                                                        waitingDialog.hide();
                                                    }, 0);
                                                    alertService.showModal({}, modalOptions555)
                                                        .then(function(result) {
                                                            deferred.reject();
                                                        });
                                                } else {
                                                    console.log("estamos OK");
                                                    deferred.resolve();
                                                    Toast.Success("Transferencia generada exitosamente ");
                                                }
                                            }
                                        }, function(error) {
                                            var modalOptions555 = {
                                                closeButtonText: 'Cerrar',
                                                headerText: 'Error',
                                                bodyText1: 'Error: No fue posible conectarse con servidor de validaciones',
                                                bodyText2: ''
                                            };
                                            setTimeout(function() {
                                                waitingDialog.hide();
                                            }, 0);
                                            alertService.showModal({}, modalOptions555)
                                                .then(function(result) {
                                                    deferred.reject();
                                                });

                                        });

                                    }
                                }
                            });
                        }
						
						
						coordenadas(scope, DocType, deferred, sharedData);
						
                    } else {
                        var reqValidate = {
                            url: "/api-tekappy/Api.php?url=getFacturaSovosGD",
                            method: "POST",
                            dataType: "json",
                            params: {
                                    "sid": TransferSlip.slip.sid,
                                    "cod_emisor": TransferSlip.slip.origstoreudf5string,
                                    "zip_emisor": TransferSlip.slip.origstorezip,
                                    "dir_emisor": TransferSlip.slip.origstoreaddress1,
                                    "cod_receptor": data[0].udf5_string,
                                    "zip_receptor": data[0].zip,
                                    "dir_receptor": data[0].address1,
                            },
                            headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
                        };
					
                        var respuesta = await $http(reqValidate);
                        if(respuesta.data.estado == "error"){
                            Toast.Error("Error", respuesta.data.msg);
                            deferred.reject();
                        }else{
                            Toast.Success('Transferencia generada exitosamente. Numero de Folio: ' + respuesta.data.folio)
                            deferred.resolve();
                        }
						
                    }
                });
            } else {
                Toast.Error(
                    "Validacion",
                    "La tienda origen debe ser distinta a la tienda destino"
                );
                deferred.reject();
            }
        }

        //else{//TEMPORAL
        //	deferred.resolve();
        //}
        return deferred.promise;
    }
);

var AfterSaveSlipVouCtrl = [
    "ModelEvent",
    function(ModelEvent) {
        var handlerAfter = function($q, Receiving) {
            var d = $q.defer();
            console.log("Receiving End Save");

            //change the first_name of the customer after it is saved
            //customer.first_name = 'John';

            d.resolve();
            return d.promise;
        };

        ModelEvent.addListener("Receiving", "onAfterSave", handlerAfter);
    },
];
window.angular.module("AfterSaveSlipVouCtrl", AfterSaveSlipVouCtrl);