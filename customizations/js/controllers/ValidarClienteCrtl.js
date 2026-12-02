/*
This directive allows us to pass a function in on an enter key to do what we want.
 */
angular.module("prismApp").directive('dlEnterKey', function () {
    return function (scope, element, attrs) {

        element.bind("keydown keypress", function (event) {
            var keyCode = event.which || event.keyCode;

            // If enter key is pressed
           if (keyCode === 13) {
                scope.$apply(function () {
                    // Evaluate the expression
                    scope.$eval(attrs.dlEnterKey);
                });

                event.preventDefault();
            }
			
        });
    };
});


function obtenerPoNo(docNo){
    ModelService.get('Document', {sid:docNo.sid}).then(function(data){
        console.log(data[0].customer_po_number);
    })
}


/* FUNCIONES PARA INTEGRACION CON GOOGLE (ARPIS)*/
function cargaAutocompleteDirecciones(arpis_dir_google){
	console.log("estoy en la funcion cargaAutocompleteDirecciones con el valor " + arpis_dir_google);
	arpis_utiliza_api_dir_google = arpis_dir_google;

	if(arpis_utiliza_api_dir_google ){ 
		console.log("mostrando api google");
		$('#direccion').attr('readonly', true);
		$('#comuna').attr('readonly', true);
		$('#ciudad').attr('readonly', true);
        $('#distrito').attr('readonly', true);
	  
	}else{ 
		$(".buscardir").hide();
		$('#direccion').attr('readonly', false);
		$('#comuna').attr('readonly', false);
		$('#ciudad').attr('readonly', false);
        $('#distrito').attr('readonly', false);
	}
	console.log("cargando autocomplete");
	// Cree el objeto de autocompletado, restringiendo la búsqueda
	  autocomplete = new google.maps.places.Autocomplete(
		 (document.getElementById('dir_autocomplete')),
		  { types: ['geocode']
			,componentRestrictions: {country: "pe"}
			});
	// Cuando el usuario selecciona una dirección en el menú desplegable
		console.log("agregando listener");
	  google.maps.event.addListener(autocomplete, 'place_changed', function() {
		fillInAddress();
	  });

}


function fillInAddress() {
    var place = autocomplete.getPlace();
    console.log("Detalles del lugar:", place);

    let dir_numero = "";
    let dir_calle = "";
    let ciudad = "";
    let comuna = "";
    let distrito = "";

    for (var i = 0; i < place.address_components.length; i++) {
        var component = place.address_components[i];
        var addressType = component.types[0];
        var val = component.long_name;

        switch (addressType) {
            case 'street_number':
                dir_numero = val;
                break;
            case 'route':
                dir_calle = val;
                break;
            case 'locality': // Ciudad o barrio
                distrito = val;
                break;
            case 'administrative_area_level_1': // Provincia / comuna
                comuna = val;
                break;
            case 'administrative_area_level_2':
                ciudad = val;
                break;
        }
    }

    // Dirección completa
    let direccion_completa = dir_calle && dir_numero ? `${dir_calle} ${dir_numero}` : 'No Ingresado';
    let comuna_valida = comuna || 'No Ingresado';
    let ciudad_valida = ciudad || 'No Ingresado';
    let distrito_valida = distrito || 'No Ingresado';

    // Establecer valores
    const campoDireccion = document.getElementById('direccion');
    const campoComuna = document.getElementById('comuna');
    const campoCiudad = document.getElementById('ciudad');
    const campoDistrito = document.getElementById('distrito');


    campoDireccion.value = direccion_completa;
    $('#direccion').attr('readonly', direccion_completa !== 'No Ingresado' ? true : false);

    campoComuna.value = comuna_valida;
    $('#comuna').attr('readonly', comuna_valida !== 'No Ingresado' ? true : false);

    campoCiudad.value = ciudad_valida;
    $('#ciudad').attr('readonly', ciudad_valida !== 'No Ingresado' ? true : false);

    campoDistrito.value = distrito_valida;
    $('#distrito').attr('readonly', distrito_valida !== 'No Ingresado' ? true : false);
}
/* END FUNCIONES PARA INTEGRACION CON GOOGLE (ARPIS)*/

function funcionCambioTipoDocumento()
{
	console.log("cambie tipo documento");
	
}	

function funcionCambioTipoCliente()
{
    var tipo = angular.element('#itemPosFlag1')[0].value;
    console.log(tipo);
    var selectElement = document.getElementById("TipoCliente");
    var selectedOption = selectElement.options[selectElement.selectedIndex].value;
    var selectElementTipoDOc = document.getElementById("itemPosFlag1");
    var selectedOptionTipoDOc = selectElementTipoDOc.options[selectElementTipoDOc.selectedIndex].value;
    selectedOptionTipoDOc = selectedOptionTipoDOc.substring(0,2);
    
    let asterisk = document.querySelectorAll('.asterisk');
    //var GiroLabel =document.getElementById("GiroLabel");

    var inputdireccion = document.getElementById("direccion");
    var inputcomuna = document.getElementById("comuna");
    var inputciudad = document.getElementById("ciudad");
    //  var inputnotas = document.getElementById("notas");
    
    if (selectedOption == 'E') {
        asterisk.forEach(function(elemento) {
            elemento.style.display = 'none';
        });
    } else {
        // Cuando el tipo de cliente es Persona Natural ('PN')
        asterisk.forEach(function(elemento) {
            elemento.style.display = 'inline';
        });
    }

    if ((selectedOption=='E'))
    {
        if(selectedOption=='E'){
                
        //    document.getElementById('notas').value='';
            document.getElementById('apellido').value=' ';
            var contenidoHTML = "Razon Social";
            var div = document.getElementById("div_nombre");
            div.innerHTML = contenidoHTML;
            var div2 = document.getElementById("div_apellido_label");
            div2.style.display = "none";
            var div3 = document.getElementById("div_apellido_field");
            div3.style.display = "none";
        //	asterisk.style.display = "inline";
            
            
        }else{
            
            //document.getElementById('notas').value='Persona Natural';
            document.getElementById('apellido').value='';
                var contenidoHTML = "Nombre";
                var div = document.getElementById("div_nombre");
                div.innerHTML = contenidoHTML;
                var div2 = document.getElementById("div_apellido_label");
                div2.style.display = "inline";
                var div3 = document.getElementById("div_apellido_field");
                div3.style.display = "inline";
                //asterisk.style.display = "none"; // Oculta el contenedor
                
        }		
    

    }
    else{
            if(selectedOption=='PN'){
                //document.getElementById('notas').value='Persona Natural';
                document.getElementById('apellido').value='';
                var contenidoHTML = "Nombre";
                var div = document.getElementById("div_nombre");
                div.innerHTML = contenidoHTML;
                var div2 = document.getElementById("div_apellido_label");
                div2.style.display = "inline";
                var div3 = document.getElementById("div_apellido_field");
                div3.style.display = "inline";
                //asterisk.style.display = "none"; // Oculta el contenedor
                
            }else{
                var contenidoHTML = "Razon Social";
                document.getElementById('apellido').value='';
                var div = document.getElementById("div_nombre");
                div.innerHTML = contenidoHTML;
                var div2 = document.getElementById("div_apellido_label");
                div2.style.display = "none";
                var div3 = document.getElementById("div_apellido_field");
                div3.style.display = "none";
                //asterisk.style.display = "inline"; // Muestra el contenedor
                
            }	
            
    
    }
}


function formatearCedula(doc, tipo) {
    // Eliminar todo lo que no sea número
    

    // Validación y formateo de DNI (8 dígitos exactos)
    if (tipo === "DNI") {
        doc = doc.replace(/[^\d]/g, '');
        if (/^\d{8}$/.test(doc)) {
            return doc; // DNI válido (sin puntos)
        } else {
            return ""; // DNI inválido
        }
    }

    // Validación y formateo de RUC (11 dígitos exactos)
    if (tipo === "RUC") {
        doc = doc.replace(/[^\d]/g, '');
        if (/^\d{11}$/.test(doc)) {
            // Validar prefijo correcto (10, 20, 15, 17 u otros asignados por SUNAT)
            const prefijo = doc.substring(0, 2);
            if (["10", "15", "17", "20"].includes(prefijo)) {
                return doc; // RUC válido
            } else {
                return ""; // Prefijo inválido
            }
        } else {
            return ""; // Longitud inválida
        }
    }

    // Si el tipo no está reconocido, devolver alfanumérico limpio
    return doc.replace(/[^a-zA-Z0-9]/g, '');
}



function validarCedula(cedula, tipo){
    return true;
    // Elimina puntos o guiones
    cedula = cedula.replace(/[^\d]/g, '');
    console.log(cedula);

    // Verifica que tenga 8 dígitos
    if (cedula.length !== 8) {
        return false;
    }

    // Separar número base y dígito verificador
    const numeroBase = cedula.slice(0, 7);
    const digitoVerificador = parseInt(cedula.slice(7, 8), 10);

    // Coeficientes para la multiplicación
    const coeficientes = [2, 9, 8, 7, 6, 3, 4];

    // Calcular la suma de los productos
    let suma = 0;
    for (let i = 0; i < numeroBase.length; i++) {
        suma += parseInt(numeroBase[i], 10) * coeficientes[i];
    }

    // Obtener el residuo de la suma módulo 10
    const residuo = suma % 10;
    const digitoCalculado = residuo === 0 ? 0 : 10 - residuo;

    // Comparar el dígito verificador calculado con el dígito ingresado
    return digitoVerificador === digitoCalculado;

}

prismApp.controller("ValidarClienteCtrl", ["$http", "$scope", "$window", "$q", "DocumentPersistedData", "ExternalDataService", "ModelService", "$state", "$stateParams", "$timeout", "$log", "NotificationService", "PrismUtilities", "prismSessionInfo", "$rootScope","Toast", "ModalSolicitudCoordenadasService", "alertService", "PosFlagControlPrismService", "modalService", function ($http, $scope, $window, $q, DocumentPersistedData, ExternalDataService, ModelService, $state, $stateParams, $timeout, $log, NotificationService, PrismUtilities, o, e, Toast, ModalSolicitudCoordenadasService, alertService, PosFlagControlPrismService, modalService) {
    var deferred = $q.defer();
    
   $scope.edades = [];

    $scope.edades.push({
        label: '18 - 20',
        value: '18-20'
    });

    // Luego seguimos desde 20 en adelante, de 5 en 5
    for (var i = 20; i < 100; i += 5) {
        var start = i;
        var end = (i + 5 > 100) ? 100 : i + 5;
        $scope.edades.push({
            label: start + ' - ' + end,
            value: start + '-' + end
        });
    }

    if ($scope.field?.service?.active?.udf3string) {
        $scope.field.service.active.udf3string = Number($scope.field.service.active.udf3string);
    }

    // Variable para guardar la selección
    $scope.formData = {
        edad: null
    };

    $scope.aplicaRetencion = "";

    $scope.clienteGenerico = function (){
        $scope.form.searchFilter = "2222222222";
        
        var monto = $scope.document.transaction_total_amt;
        if(monto >= 500000){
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
                            bodyText1: 'Las coordenadas ingresadas no son validas (Monto mayor a $500000).',
                            bodyText2: ''
                        };
                        $(".modal").remove();
                        $(".modal-backdrop").remove();
                        setTimeout(function () { waitingDialog.hide(); }, 0);
                        alertService.showModal({}, modalOptions)
                        
                    }else{	
                        if(result == 'No'){
                            return null;
                        }else{
                            var reqUploadSettings = {
                                        url: "/api-arpis/Api.php?url=getCoordenadas",
                                        method: "POST",
                                        dataType: "json",
                                        contentType: 'application/json',
                                        params: {
                                            "json": result,
                                            "tienda": 4,
                                            "opcion": "PAGO",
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
                                    alertService.showModal({}, modalOptions555);
                                }else{
                                    if(respuesta[0].ESTADO == "0"){
                                        var modalOptions555 = {
                                        closeButtonText: 'Cerrar',
                                        headerText: 'Error',
                                        bodyText1: 'Las coordenadas ingresadas no son validas',
                                        bodyText2: ''
                                        };
                                        setTimeout(function () { waitingDialog.hide(); }, 0);
                                        alertService.showModal({}, modalOptions555);
                                    }else{
                                        $scope.buildQueryVC();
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
                                alertService.showModal({}, modalOptions555);
                            
                            });
                            
                        }	
                    }
                }
            );

        }else{
            $scope.buildQueryVC();
        } 
    }

    $scope.deshabilitarIva = true;
    $scope.mostrarConsumidorFinal = true;


    $scope.$watch('direccionModel', function () {    
        const dirInput = document.getElementById("dir_autocomplete");
        const ciuInput = document.getElementById("ciudad");
        const comInput = document.getElementById("comuna");
        const direcionInput = document.getElementById("direccion");
        const distritoInput = document.getElementById("distrito");
        
        if (dirInput.value.trim() !== "" && ciuInput.value.trim() === "No Ingresado") {
            $('#ciudad').attr('readonly', false);
        } else {
            $('#ciudad').attr('readonly', true);
        }

        if (dirInput.value.trim() !== "" && comInput.value.trim() === "No Ingresado") {
            $('#comuna').attr('readonly', false);
        } else {
            $('#comuna').attr('readonly', true);
        }
        
        if (dirInput.value.trim() !== "" && direcionInput.value.trim() === "No Ingresado") {
            $('#direccion').attr('readonly', false);
        } else {
            $('#direccion').attr('readonly', true);
        }

        if (dirInput.value.trim() !== "" && distritoInput.value.trim() === "No Ingresado") {
            $('#distrito').attr('readonly', false);
        } else {
            $('#distrito').attr('readonly', true);
        }
        
        
    });

    $scope.checkCambioBandera = function(strSearchType){
        //Obtencion del sid del documento por URL
        const hash = window.location.hash;
        const match = hash.match(/\/docs\/(\d+)\/new/);
        const id = match ? match[1] : null;
        var pos_flag = $scope.$parent.$parent.$parent.$parent.document.pos_flag1;

        if(strSearchType == 6){
            PosFlagControlPrismService.updatePosFlag(id,1,'01 Factura Elect.');
        }else if((strSearchType == 7 || strSearchType == 4 || strSearchType == 90) && pos_flag != '01 Fact Tax Free'){
            var modalOptions = {
                closeButtonText: "NO",
                actionButtonText: "SI",
                bodyText: "Desea cambiar a Factura Tax Free",
                headerText: "Confirmar tipo de documento",
            };

            modalService.showModal({}, modalOptions).then(function(confirm) {
                if(confirm == "Si"){
                    PosFlagControlPrismService.updatePosFlag(id,1,'01 Fact Tax Free');
                }
            })
        }    
    }

    $scope.blockCampos = true;

    $scope.buildQueryVC = async function ($event) {
        console.log("este es el scope searchtype");
        console.log($scope.searchType);
        console.log("este es el scope");
        console.log($scope);
        var clienteDef = document.getElementById("TipoCliente");
        clienteDef.options.selectedIndex = 0;
        var strSearchType = $scope.searchType;
        var strDocumentIdClient = $scope.form.searchFilter;
        var formateado;
        if(strSearchType == "udf1string"){
            formateado =  formatearCedula(strDocumentIdClient, 'RUC');
        }else if(strSearchType == "info1"){
            formateado =  formatearCedula(strDocumentIdClient, 'DNI');
        }else if(strSearchType == "emailaddress"){
            formateado = strDocumentIdClient 
        }else{
            formateado = formatearCedula(strDocumentIdClient, 'PASS');
        }

        if (formateado !== "") strDocumentIdClient = formateado;
    
        if(strSearchType == "udf1string"){
            clienteDef.options.selectedIndex = 1;
        }else{
            clienteDef.options.selectedIndex = 0;
        }
    
        funcionCambioTipoCliente();
        
        var palabras = strDocumentIdClient.split(" ");
        var filter ='';
        if (strSearchType == 'fullname'){
            funcionCambioTipoCliente();
            filter = '(first_name,lk,' + palabras[0] + '*)AND((subsidiary_number,eq,5)OR(share_type,eq,1))AND(customer_type,eq,0)AND(customer_active,eq,true)';
        }else if(strSearchType == 'emailaddress'){
            filter = '(email_address,lk,' + strDocumentIdClient +'*)AND((subsidiary_number,eq,5)OR(share_type,eq,1))AND(customer_type,eq,0)AND(customer_active,eq,true)';
            filter = encodeURIComponent(filter);
        }

        
        else
        {
            //strDocumentIdClient= formatearCedula(strDocumentIdClient);
        // document.getElementById('notas').value='Persona Natural';
            funcionCambioTipoCliente();

            if ((strDocumentIdClient.indexOf('-')==-1) && (strDocumentIdClient.length>1))

                $scope.$parent.form.searchFilter=strDocumentIdClient;

                filter = '(info1,lk,' + strDocumentIdClient + '*)AND((subsidiary_number,eq,5)OR(share_type,eq,1))AND(customer_type,eq,0)AND(customer_active,eq,true)';
        }

        document.getElementById("dir_autocomplete").value = "";
        
        ModelService.get('Customer', {
            filter: filter
        })
        .then(function (customers) {
            console.log("customers");
            console.log(customers);
            $scope.customers = customers;
            if (customers.length > 0) {
                if (strDocumentIdClient.length>0)
                    if (strDocumentIdClient.substring(strDocumentIdClient.length-1)!='*')
                        $scope.form.searchFilter=strDocumentIdClient + '*';
                formDialog.closeForm('ValidarClienteForm');
                    if(customers.length == 1){
                        $scope.checkCambioBandera(customers[0].info2); 
                    }
                        $scope.buildQuery($event);
            } else {

                var input = document.getElementById("info1");
                var input2 = document.getElementById("tipoDocumento");
                if(strSearchType == 'firstname' || strSearchType == 'emailaddress'){
                    
                    input.disabled = false;
                    input2.disabled = false;
                }else{
                    input.disabled = true;
                    input2.disabled = true;
                }

                $scope.form.searchFilter.disable = true;
                formDialog.setDocumentId(strDocumentIdClient);
                formDialog.openForm('ValidarClienteForm');

                if(strSearchType == 'firstname' || strSearchType == 'emailaddress'){
                    formDialog.setDocumentId("");
                    if(strSearchType == 'firstname'){
                        document.getElementById("nombre1").value = strDocumentIdClient;
                    }else{
                        document.getElementById("correo").value = strDocumentIdClient; 
                    }
                    
                }else{
                    formDialog.setDocumentId(strDocumentIdClient);
                    document.getElementById("nombre1").value = ""
                }
                
                
                /*VERIFICACION para datos locales cuando se utilizan muchas tiendas apuntando a un solo webclient ARPIS*/
                var arpis_dataConfiguracion;
                var arpis_dir_google_local = arpis_dir_google;
                ModelService.get('Proxy').then(function(datawk){
                        workstation_name= datawk[0]['workstation_name'];
                        ModelService.get('Proxy',{filter:'workstation_name,eq,'+ workstation_name,cols:'sid'}).then(function(data){
                            ModelService.get('ProxyExtension',{proxy_sid:data[0].sid,cols:'*'}).then(function(datas){
                                if(datas[0] === undefined || datas[0] === "undefined" || datas[0] === "" ){
                                    arpis_dir_google_local = arpis_dir_google;
                                    cargaAutocompleteDirecciones(arpis_dir_google_local);
                                }else{
                                    vyv_dataConfiguracion = datas[0]['configuration'];
                                    if(vyv_dataConfiguracion === undefined || vyv_dataConfiguracion === "undefined" || vyv_dataConfiguracion === "" ){
                                        arpis_dir_google_local = arpis_dir_google;	
                                        cargaAutocompleteDirecciones(arpis_dir_google_local);
                                    }else{
                                        var lisconfiguration = JSON.parse(datas[0]['configuration']);
                                        try{
                                            var vyv_utiliza_api_google_proxy = lisconfiguration.UtilizaApiGoogle;
                                            if(vyv_utiliza_api_google_proxy == undefined || vyv_utiliza_api_google_proxy == "undefined" || vyv_utiliza_api_google_proxy === undefined || vyv_utiliza_api_google_proxy === "undefined" || vyv_utiliza_api_google_proxy === "" ){
                                                arpis_dir_google_local = arpis_dir_google;
                                                cargaAutocompleteDirecciones(arpis_dir_google_local);									
                                            }else{	
                                                if(vyv_utiliza_api_google_proxy == "NO"){
                                                    arpis_dir_google_local = false;
                                                    cargaAutocompleteDirecciones(arpis_dir_google_local);
                                                }else{
                                                    arpis_dir_google_local = true;
                                                    cargaAutocompleteDirecciones(arpis_dir_google_local);
                                                }
                                            }
                                        } catch (error) {
                                            arpis_dir_google_local = true;
                                            cargaAutocompleteDirecciones(arpis_dir_google_local);
                                        }		
                                    }	
                                }	
                            })			
                        })	
                }, function (error) {		
                    console.log("error " + error);
                });					
                console.log("termine llamado al proxy");
                
                
                
                document.getElementById('nombre1').focus();
                /*END VERIFICACION para datos locales cuando se utilizan muchas tiendas apuntando a un solo webclient ARPIS*/
                
                
            }
        });

        deferred.resolve();
        
            
        
    };

    $scope.quickCustomer = function ($event) {
	//$scope.form.searchFilter.disable = true;
        formDialog.setDocumentId(formatearCedula(strDocumentIdClient));
        formDialog.openForm('ValidarClienteForm');
		console.log("en quick customer");
        deferred.resolve();
    };

    $scope.GuardarCliente = function ($event) {

        var selectElement = document.getElementById("TipoCliente");
        var selectedOption = selectElement.options[selectElement.selectedIndex].value;

        document.getElementById("info1").removeAttribute("required");
        document.getElementById("correo");

        var selectElementTipoDOc = document.getElementById("itemPosFlag1");

        var nomb = document.getElementById('nombre1').value;
        var apel = document.getElementById('apellido').value;
        var cedu = document.getElementById('info1').value.toUpperCase();
       // var notas = document.getElementById('notas').value;
        var direc = document.getElementById('direccion').value
        var comuna = document.getElementById('comuna').value;
	    var ciudad = document.getElementById('ciudad').value;
        var distrito = document.getElementById('distrito').value;
        var correo = document.getElementById("correo").value;
        var telefono = document.getElementById("telefono").value;
        var sexo = document.getElementById("sexo").value;
        var edad = document.getElementById("edad").value;
        var inputdireccion = document.getElementById("direccion");
        var inputcomuna = document.getElementById("comuna");
        var inputciudad = document.getElementById("ciudad");
      //  var inputnotas = document.getElementById("notas");

        var selectElementTipoCliente = document.getElementById("TipoCliente");
        var selectedOptionTipoCliente = selectElementTipoCliente.options[selectElementTipoCliente.selectedIndex].value;
	

        //var ddlSexo = document.getElementById("sexo");
        //var selectedValueSexo = ddlSexo.options[ddlSexo.selectedIndex].value;
        //var ddlTipoCliente = document.getElementById("tipoCliente");
        //var selectedValueTipoCliente = ddlTipoCliente.options[ddlTipoCliente.selectedIndex].value;
        var msgValidation = "El (los) siguiente(s) campo(s) es(son) requerido(s): ";
        var msgValidationTipoIdentidad = ". \nEl campo RFC debe contener solo ";
        var blnTodoOk = true;

        if (nomb == "") {
            msgValidation += "\n * Nombre";
            blnTodoOk = false;
        }
        if (apel == "") {
            msgValidation += "\n * Apellido";
            blnTodoOk = false;
        }
		
        var tipo = angular.element('#itemPosFlag1')[0].value;
        

		if ((direc == "") && ((document.getElementById("TipoCliente").value == "PN"))) {
            msgValidation += "\n * Distrito";
            blnTodoOk = false;
        }
        /*
		if ((comuna == "") && ((document.getElementById("TipoCliente").value != "PN"))) {
				msgValidation += "\n * Departamento";
				blnTodoOk = false;
			}*/

            
		if ((ciudad == "")){
				msgValidation += "\n * Departamento";
				blnTodoOk = false;
			}
        
        if ((correo == "")){
            msgValidation += "\n * Correo";
            blnTodoOk = false;
        }

        if ((telefono == "")){
            msgValidation += "\n * Telefono";
            blnTodoOk = false;
        }

        if ((sexo == "") && ((document.getElementById("TipoCliente").value == "PN"))) {
            msgValidation += "\n * Sexo";
            blnTodoOk = false;
        }

        if ((edad == "") && ((document.getElementById("TipoCliente").value == "PN"))) {
            msgValidation += "\n * Edad";
            blnTodoOk = false;
        }
                        

		/*if ((notas == "") && ((document.getElementById("TipoCliente").value != "PN"))){
				msgValidation += "\n * Giro";
				blnTodoOk = false;
			}*/

		if (direc.length > 40) {
            msgValidation += ". \nEl campo Direccion no puede ser mayor a 40 caracteres. ";
                blnTodoOk = false;
         }	


        var strSearchType = $scope.searchType;
		
        if(strSearchType == "udf1string"){
            info1.value =  formatearCedula(info1.value, 'RUC');
            cedula = validarCedula(info1.value, 'RUC');
        }else if(strSearchType == "info1"){
            info1.value =  formatearCedula(info1.value, 'DNI');
            cedula = validarCedula(info1.value, 'DNI');
        }else if(strSearchType == "udf2string"){
            if(info1.value.length > 9 || info1.value.length < 6){
                msgValidation += ". \nPasaporte supera los limites de largo";
                blnTodoOk = false;
            }
            info1.value = formatearCedula(info1.value, 'PASS');
            cedula = validarCedula(info1.value, 'PASS');
        }else{
            info1.value = formatearCedula(info1.value, 'PASS');
            cedula = validarCedula(info1.value, 'PASS');
        }
        cedu = info1.value;

        if(!cedula || cedu == ""){
            msgValidation += ". \nFormato de Núm Doc. incorrecto";
            blnTodoOk = false;
        }


        if (blnTodoOk) msgValidation = "";

        var regexMail = /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/;

        
             
       
        if(document.getElementById('correo').value.length != 0){

            if (!regexMail.test(document.getElementById('correo').value)) {
                msgValidation += "\n Formato de correo inválido.";
                blnTodoOk = false;
            }
        }
        if(blnTodoOk){
            function checkIfEmailExists() {
                return new Promise((resolve, reject) => {
                    var blnTodoOK = true;
        
                    var reqSettings = {
                        url: "/api-arpis/Api.php?url=getEmailsExistentes",
                        method: "GET",
                        dataType: "json",
                        contentType: 'application/json',
                        params: {
                            "email": document.getElementById("correo").value ,
                        },
                        headers: {
                            "accept": "application/json; charset=utf-8;",
                            "Access-Control-Allow-Origin": "*"
                        }
                    };
                    $http(reqSettings).then(function (response) {
                        try{
                            var payment = angular.fromJson(response.data);
                            console.log(response);
                            console.log(response.data);
                            var jsonRespuesta = angular.fromJson(payment[0]);
                            
                            var cust_sid = jsonRespuesta['CUST_SID'];
                            console.log("Cust_sid" + cust_sid);
                            blnTodoOK = false;
                            resolve(blnTodoOK);
                            
                            
                        }catch(err){
                            
                            console.log(err);
                            resolve(blnTodoOK);
                        }
                        
                       
                    }).catch(reject);
                });
            }

            checkIfEmailExists().then(blnTodoOk =>{
                console.log( "check todo ok " + blnTodoOk);
                if (blnTodoOk) {
                    //Validar si el customerID ya existe en PRISM
                    
                    var customer = ModelService.create('Customer');

                    console.log(customer);
                    if(nomb.length > 30 && !customer.last_name){
                         customer.first_name = nomb.substring(0, 30);
                         customer.last_name = nomb.substring(30);
                    }else{
                        customer.first_name = nomb;
                        customer.last_name = apel;
                    }

                    if(cedu == ""){
                        customer.info1 = "XAXX010101000";
                    }else{
                        customer.info1 = cedu;
                    }

                    if(strSearchType == "info1"){
                        customer.info2 = "1";
                    }else if(strSearchType == "udf1string"){
                        customer.udffield01 = cedu;
                        customer.info2 = "6";
                    }else if(strSearchType == "udf3string"){
                        customer.udffield03 = cedu;
                        customer.info2 = "4";
                    }else if(strSearchType == "udf5string"){
                        customer.udffield05 = cedu;
                        customer.info2 = "90";
                    }
                    else{
                        customer.udffield02 = cedu;
                        customer.info2 = "7";
                    }


                    //customer.info2 = selectedOptionTipoCliente;

                    $scope.form.searchFilter = document.getElementById('info1').value;

                    document.getElementById('info1').value=cedu;

                    var sexo = document.getElementById("sexo").value;


                    let fecha = document.getElementById("fecha_nacimiento").value;

                    customer.alternate_id1 = fecha
                    customer.udfclob01 = sexo;

                    if ($scope.formData.edad) {
                        customer.udfclob02 = $scope.formData.edad.value;
                    }

                    /*
                    $scope.info1Value=cedu;
                    $scope.$parent.form.searchFilter=cedu;*/
        
        
                    if(info1.value.length != 0 && info1.value != "XAXX010101000"){
                        filter = 'info1,eq,' + customer.info1;
                    }else{
                        filter = 'info1,eq,' + "9999999";
                    }
        
                    //Validar si el customerID ya existe en PRISM
                    ModelService.get('Customer', {
                        filter: filter
                    })
                    .then(function (customers) {
                        if (customers.length>0 && info1.value.length != 0)
                        {
                            NotificationService.addAlert("No se puede crear el cliente porque ya este ID existe con otro Cliente", '1185');
                            
                        }
                        else//crea el usuario
                        {
                            //if (notas != "")
                            //    customer.Notes = notas;
                            //else
                            //    customer.Notes='Persona Natural';
                            try{

                                $http.get("/api-arpis/Api.php?url=getTypeSids", {
                                    headers: {
                                        "accept": "application/json",
                                        "auth-session": sessionStorage.getItem("PRISMAUTH")
                                    }
                                }).then(async function (responseSid) {
                                    console.log("response Sid");
                                    console.log(responseSid);
                                    var responseData = responseSid.data;
                                    console.log("Data");
                                    console.log(responseData)
			                        var jsonSids = angular.fromJson(responseData[0]);
                                    console.log(jsonSids);
                                    try{
                                        var queryAdrSid = jsonSids['ADRTYPESID'];
                                        var queryEmlSid = jsonSids['EMLTYPESID'];
                                        var queryPhnSid = jsonSids['PHNTYPESID'];
                                    }catch(err){
                                        var queryAdrSid = "1";
                                        var queryEmlSid = "1";
                                        var queryPhnSid = "!";
                                    }
                                    /*
                                    var queryAdrSid = jsonSids['ADRTYPESID'];
                                    var queryEmlSid = jsonSids['EMLTYPESID'];
                                    var queryPhnSid = jsonSids['PHNTYPESID'];*/

                                    var blnnewAdd = false;
                                    var blnnewEml = false;
                                    var blnnewPhn = false;
                                    var blnnewPhnO = false;
                                    var tflag = 0;
                        
                                    
                        
                                    var newEml = ModelService.create('Email');
                                    newEml.field = document.getElementById('correo').value;
                        
                                    var emlType = null;
                                    if (newEml.field != "") {
                                        blnnewEml = true;
                                        tflag++;
                                        emlType = await ModelService.get("Emailtype", {
                                            cols: "sid,email_type",
                                            filter: "sbs_sid,eq," + o.get().subsidiarysid,
                                            sort: "email_type,asc"
                                        })
                                        newEml.Email_Address = newEml.field;
                                        newEml.Primary_Flag = true;
                                        console.log("aqui esta el email type " + emlType);
                        
                                    }
                        
                                    var newPhn = ModelService.create('Phone');
                                    newPhn.field = document.getElementById('telefono').value;
        
                                    var phnType = null;
                                    if ((newPhn.field != "")) {
                                        blnnewPhn = true;
                                        tflag++;
                                        phnType = await ModelService.get("Phonetype", {
                                            cols: "sid,phone_type",
                                            filter: "sbs_sid,eq," + o.get().subsidiarysid,
                                            sort: "phone_type,asc"
                                        });
                                        if (newPhn.field != "") {
                                        newPhn.Phone_No = newPhn.field;
                                        newPhn.Primary_Flag = true;
                                        }
                                    }
                        
                                    var nflag = 0;
                                    var cust_sid = "";
                                    var promise = customer.insert().then(function (data) {
                                        cust_sid = customer.sid;
    
                                        setTimeout(function() { 
                                            if (blnnewEml) {
                                                console.log("QUERY SID");
                                                console.log(queryEmlSid);
                                                
                                                newEml.Email_type_SID = queryEmlSid;
                                                
                                                console.log(newEml.Email_type_SID);
                                                
                                                    customer.addEmail(newEml);
                                                    nflag = 3;
                                                
                                            }
        
                                            if (blnnewPhn) {
                                                
                                                    newPhn.Phone_Type_SID = queryPhnSid;

                                                    nflag = 2;
                                    
                                            }
                                            

                                            promise.then(async function () {

                                                if (tflag > 1) {
                                                    var data = await ModelService.get('Customer', {
                                                        sid: cust_sid
                                                    })
                                                    var newCust = data[0];
                                                    if (blnnewPhn && (nflag == 2)) {
                                                        newCust.addPhone(newPhn).then(function(data){
                                                            console.log("respuesta de agregar el phone : ");
                                                            console.log(data);
                                                        });
                                                        nflag = 2;
                                                    } else {
                                                        if (blnnewEml && (nflag != 3)) {
                                                            newCust.addEmail(newEml);
                                                            nflag = 3;
                                                        } 
                                                    }
                                                    
                                                    if (tflag > 2) {
                                                        var data = await ModelService.get('Customer', {
                                                            sid: cust_sid
                                                        })
                                                        var newCust = data[0];
                                                        if (blnnewEml && (nflag != 3)) {
                                                            newCust.addEmail(newEml);
                                                            nflag = 3;
                                                        }
                                                        
                                                    }
                                                }
                                                
                                                let session = angular.fromJson(sessionStorage.getItem('session'));

                                                var reqUploadSettings = {
                                                    url: "/api-arpis/Api.php?url=insertAddress",
                                                    method: "POST",
                                                    dataType: "json",
                                                    contentType: "application/json",
                                                    params: {
                                                        "cust_sid": cust_sid,
                                                        "controller_sid": session.controllersid,
                                                        "address1": document.getElementById('direccion').value,
                                                        "address2": document.getElementById('comuna').value,
                                                        "address3": document.getElementById('ciudad').value,
                                                        "address4": document.getElementById('distrito').value
                                                         
                                                    },
                                                    headers: {
                                                    accept: "application/json; charset=utf-8;",
                                                    },
                                                };

                                                var respuesta = await $http(reqUploadSettings);

                                                document.getElementById('nombre1').value = "";
                                                document.getElementById('apellido').value = "";
                                                document.getElementById('direccion').value = "";
                                                document.getElementById('ciudad').value = "";
                                                document.getElementById('comuna').value = "";
                                                document.getElementById('distrito').value = "";
                                                document.getElementById('correo').value = "";
                                                document.getElementById('telefono').value = "";
                                                //ddlSexo.selectedIndex = 0;
                                                //ddlTipoCliente.selectedIndex = 0;
                                            })
                                        }, 1500);
                                    });
                                    
                                    formDialog.closeForm('ValidarClienteForm');
                                    deferred.resolve();

                                    $timeout(function() {
                                        $scope.buildQueryVC();
                                      }, 500);
                                    
                                });


                                
                            }catch(error){
                                NotificationService.addAlert("Error al ingresar información de contacto", '1185');
                            }
                        }
                        
                    });
        
                    
        
                } else {
                    NotificationService.addAlert("Correo ingresado ya se encuentra registrado con otro cliente", '1185');
                }
            });
        }else {
            NotificationService.addAlert(msgValidation, '1185');
        }

        
    };


    $scope.FormatearInfo1 = function($event){
        var RFC_Ori = $scope.field.service.active.info1;
		var RFC = $scope.field.service.active.info1;

        var info2 = $scope.field.service.active.info2;

        if(info2 == "1"){
            RFC= formatearCedula(RFC, 'DNI');
            
        }else if(info2 == "6"){
            RFC= formatearCedula(RFC, 'RUC');
            $scope.field.service.active.udf1string = RFC;
        }else if(info2 = "7"){
            RFC= formatearCedula(RFC, 'PASS');
            $scope.field.service.active.udf2string = RFC;
        }else if(info2 = "4"){
            RFC= formatearCedula(RFC, 'PASS');
            $scope.field.service.active.udf3string = RFC;
        }else if(info2 = "90"){
            RFC= formatearCedula(RFC, 'PASS');
            $scope.field.service.active.udf5string = RFC;
        }

        var blnTodoOk=true;
        var msgValidation="";

        var cedula;

        if(RFC == ""){
            msgValidation += ". \nFormato de DNI incorrecto";
            blnTodoOk = false;
        }

        if(info2 == "7" && RFC.length > 9 || RFC.length < 6){
            msgValidation += "\nPasaporte supera los limites de largo";
            blnTodoOk = false;
        }
            
        if (blnTodoOk==false)
        {
            var element = document.getElementById('info1');
            element.focus();
            //RFC = RFC_Ori;
            //$scope.field.service.active.info1=formatearCedula(RFC, 'CI');
            //document.getElementById('info1').value=formatearCedula(RFC, 'CI');
            Toast.Error('Validacion Cliente',msgValidation);
            blnTodoOk = true;
        }
        
        //if ((RFC.indexOf('-')==-1) && (RFC.length>1))
        //$scope.field.service.active.info1=formatearCedula(RFC, 'CI');
		//document.getElementById('info1').value=formatearCedula(RFC, 'CI');
		return false;
    }

    $scope.cambiarDNI = function(){
        var info2 = $scope.field.service.active.info2;
    
        if(info2 == "1"){        
            document.getElementById("info1Label2").textContent = 'DNI';
        }else if(info2 == "6"){
            document.getElementById("info1Label2").textContent = 'RUC';
        }else if(info2 == "7"){
            document.getElementById("info1Label2").textContent = 'Pasaporte';
        }else if(info2 == "4"){
            document.getElementById("info1Label2").textContent = 'DI Extranjero';
        }else if(info2 == "90"){
            document.getElementById("info1Label2").textContent = 'Salvoconducto';
        }
    }

    $scope.ValidarInfo2 = function($event){
        var info2 = $scope.field.service.active.info2;
        
        /*
        if ((info2!="PN") && (info2!="E"))
        {
            var element = document.getElementById('info2');
            element.focus();
            Toast.Error('Validacion Cliente',"Por favor complete el campo Tipo Cliente con los siguientes valores PN para personas naturales o E para Empresas");
        }*/
                

    }

    $scope.$watch("field.service.active.alternateid1", function(nuevaFecha) {
        console.log("cambio");
        console.log(nuevaFecha);
        if (nuevaFecha) {
            console.log("Fecha cruda:", nuevaFecha);

            // nuevaFecha = "1948-07-21"
            let partes = nuevaFecha.split("-");
            let fechaObj = new Date(partes[0], partes[1] - 1, partes[2]);

            if (!isNaN(fechaObj.getTime())) {
                console.log("Asignando a ng-model:", fechaObj);
                $scope.fechaNacimiento = fechaObj;
            } else {
                console.warn("Fecha inválida:", nuevaFecha);
            }
        }
    });

    $scope.guardarFecha = function() {
        if ($scope.fechaNacimiento instanceof Date && !isNaN($scope.fechaNacimiento)) {
            let yyyy = $scope.fechaNacimiento.getFullYear();
            let mm = String($scope.fechaNacimiento.getMonth() + 1).padStart(2, "0");
            let dd = String($scope.fechaNacimiento.getDate()).padStart(2, "0");

            // Generar string final en formato yyyy-mm-dd
            let fechaStr = `${yyyy}-${mm}-${dd}`;

            // Guardar en alternate_id1
            $scope.field.service.active.alternateid1 = fechaStr;

            console.log("Guardando en alternate_id1:", fechaStr);
        } else {
            console.warn("Fecha inválida, no se puede guardar:", $scope.fechaNacimiento);
        }
    };

    $scope.cargarDatos = function(){
        console.log($scope.field.service.active);
        var edad = $scope.field.service.active.udfclob02;
        var genero = $scope.field.service.active.udfclob01;

        console.log(edad);
        console.log(genero);
        
    }
	
	

    
}]);
