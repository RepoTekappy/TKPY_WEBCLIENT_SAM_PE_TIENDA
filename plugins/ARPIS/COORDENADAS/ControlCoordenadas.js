ButtonHooksManager.addHandler(['before_posItemDiscountChange'],
    function(ModalSolicitudCoordenadasService,$q, alertService,DocumentPersistedData, NotificationService, $uibModal,$http, Templates, ModelService,$rootScope,HookEvent, md5, modalService) {
        var deferred = $q.defer();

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
				  <label class="col-xs-4 text-right">
					<span data-translate="1011">Nombre de usuario</span>:
				  </label>
				  <div class="col-xs-8">
					<input type="text" name="overrideUser" id="overrideUser" class="form-control" ng-required="true" ng-model="form.username" />
				  </div>
				</div>
				<div class="col-xs-4 text-right">
				  <p class="form-control-static">
					<strong><span data-translate="1212">Contraseña</span>:</strong>
				  </p>
				</div>
				<div class="col-xs-8">
				  <input type="password" autocomplete="off" name="overridePassword" id="overridePassword" class="form-control" ng-keydown="onEnterKeyPress($event)" ng-required="true" ng-model="form.password" />
				</div>
			  </div>
			  <label class="control-label"></label>
			</div>`,
			headerText: "Permisos - POS - Imprimir actualizado"
		};
	
		modalService.showModal({}, modalOptions).then(function(confirm){
			if(confirm == "Si"){
				var username = document.getElementById('overridePassword').value;
				var password = document.getElementById('overrideUser').value;
	
				$http({method: "POST",
					url:
					  "/v1/rest/auth/override?lifecycle=onetime&usr=" +
					  username +
					  "&pwd=" +
					  md5.createHash(password),
					data: {
						permissions: ["returnitem"]},
				  }).then(
					function(response){
						console.log("respuesta");
						console.log(response);
						deferred.resolve();
					}
				  ).catch(function(error) {
					console.error('Error de login', error);
					var modalOptions = {
						closeButtonText: 'Ok',
						headerText: 'Permisos',
						bodyText1: 'Usted no tiene permiso para acceder a este área.',
						bodyText2: ''
					};
					$(".modal").remove();
					$(".modal-backdrop").remove();
					setTimeout(function () { waitingDialog.hide(); }, 0);
					alertService.showModal({}, modalOptions)
						.then(function (result) {
							deferred.reject();
						});
					});
			}else{
				deferred.reject();
			}
			
		});
        /*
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
										"tienda": 2,
										"opcion": "DESCUENTO",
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
						
					}	
				}
			}
		);*/
		
        return deferred.promise;
    }
);