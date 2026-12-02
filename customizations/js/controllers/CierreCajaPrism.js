prismApp.controller("CierreCajaCtrl", ["alertService","$http", "$scope", "$window", "$q", "DocumentPersistedData", "ExternalDataService", "ModelService", "$state", "$stateParams", "$timeout", "$log", "NotificationService", "PrismUtilities", "prismSessionInfo", "$rootScope", "Toast",
function (alertService,$http, $scope, $window, $q, DocumentPersistedData, ExternalDataService, ModelService, $state, $stateParams, $timeout, $log, NotificationService, PrismUtilities, o, e, Toast) {

    var deferred = $q.defer();

    $scope.consultarReintento = async function (ctrl) {
        console.log(ctrl);
        if(sessionStorage.getItem("TimeoutRPC") == "true"){
            sessionStorage.setItem("TimeoutRPC", "false")

            setTimeout(function () {
                $timeout(function() {
                    ctrl.actionButtons.buttons[2].click();
                }, 200); 
                
            }, 3000);
        }
    }


}])
 