
window.angular.module('prismPluginsEniac.service.ModalManualService',[])
.service('modalManualService', ['$uibModal','$q','ModelService','$http','$log','$sce','prismSessionInfo','ItemReturnIRSCtrlPrismService','$window', 'InvcSidService', 'Toast', 'modalService',
// NB: For Angular-bootstrap 0.14.0 or later, use $uibModal above instead of $modal
function ($uibModal,$q,ModelService,$http,$log,$sce,prismSessionInfo,ItemReturnIRSCtrlPrismService,$window, InvcSidService, Toast, modalService) {

    var modalDefaults = {
        backdrop: true,
        keyboard: true,
        modalFade: true,
        templateUrl: '/customizations/template/Modal/ManualModal.htm'
    };
	var d = new Date();
	
    var modalOptions = {
        closeButtonText: 'Cancelar',
        actionButtonText: 'Continuar',
        headerText: 'Solicitud de Información',
        bodyText1: 'Perform this action?',

    };

    this.showModal = function (customModalDefaults, customModalOptions) {
        if (!customModalDefaults) customModalDefaults = {};
        customModalDefaults.backdrop = 'static';
        return this.show(customModalDefaults, customModalOptions);
    };
    this.show = function (customModalDefaults, customModalOptions) {
        //Create temp objects to work with since we're in a singleton service
        var tempModalDefaults = {};
        var tempModalOptions = {};
        var deferred = $q.defer();

        //Map angular-ui modal custom defaults to modal defaults defined in service
        angular.extend(tempModalDefaults, modalDefaults, customModalDefaults);

        //Map modal.html $scope custom properties to defaults defined in service
        angular.extend(tempModalOptions, modalOptions, customModalOptions);

        if (!tempModalDefaults.controller) {
            tempModalDefaults.controller = function ($scope, $uibModalInstance) {
                $scope.modalOptions = tempModalOptions;
			
                $scope.modalOptions.ok = async function () {
					
                    if(!$scope.modalOptions.resultado){
                        Toast.Error("Error", "Trama vacia")
                    }else{

                        var modalOptionsConf = {
                            closeButtonText: 'Cancelar',
                            actionButtonText: 'Continuar',
                            headerText: 'Solicitud de Información',
                            bodyText: '¿Desea enviar la trama?',

                        };
                        modalService.showModal({}, modalOptionsConf).then(async function (confirm) {
                            console.log(confirm);
                            
                            if(confirm == "Si"){
                                var reqValidate = {
                                    url: "/api-tekappy/Api.php?url=retryFacturaSovos",
                                    method: "POST",
                                    dataType: "json",
                                    params: {"sid": $scope.modalOptions.DocSID,
                                            "sData" : $scope.modalOptions.resultado,
                                            "ncaja" : $scope.modalOptions.ncaja,
                                            "tipo_doc" : $scope.modalOptions.tipo_doc,
                                            "folio" : $scope.modalOptions.scope.folio,
                                        
                                        },
                                    headers: { "accept":"text/json; charset=ISO-8859-1;", "auth-session":sessionStorage.getItem("PRISMAUTH")}
                                };

                                
                                waitingDialog.show('Iniciando Proceso de Notificaci\u00F3n de  Documento Electr\u00F3nico');
                                await $http(reqValidate).then(function(response){
                                    setTimeout(function () { waitingDialog.hide(); }, 0);
                                    if(response.data.estado == "error"){
                                        Toast.Error("Error", response.data.msg);
                                        deferred.reject();
                                    }else{
                                        
                                        Toast.Success('Generada y Firmada Exitosamente. Numero de Folio: ' + response.data.folio)
                                        deferred.resolve();
                                    }
                                    
                                })
                            }
                            
                        })

                    }	
					//return deferred.promise;
                };

                $scope.modalOptions.close = function (result) {
                    //$uibModalInstance.dismiss('cancel');
                    $uibModalInstance.close(result);
					
                };
            };
        }
		
		

        return $uibModal.open(tempModalDefaults).result;
    };

}]);
