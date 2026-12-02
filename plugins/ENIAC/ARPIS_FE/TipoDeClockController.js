prismApp.controller("TipoDeClock", ["$http", "$scope","NotificationService", "$timeout", "$rootScope", "ModelService",function ($http, $scope, NotificationService,$timeout, $rootScope, ModelService) {

    $scope.cambiarTipo = function(clock_type){
        console.log("Tipo de clock");
        console.log(clock_type);

        var scopeClock = angular.element(document.getElementById("clockItBtn")).scope()
        console.log(scopeClock);
        var tipoClock = angular.element("#tipoClock").val();
        console.log(tipoClock);

        var opc = 0;

        if(tipoClock == "entradaCol"){
            scopeClock.tcRefService.active.event_type = 3;
            opc = 1;
        }else if(tipoClock == "salidaCol"){
            scopeClock.tcRefService.active.event_type = 4;
            opc = 4;
        }

        scopeClock.clockIt();
        /*
        if(opc == 1 || opc == 4){
            var reqSettings = {
                url: "/api-arpis/Api.php?url=getChecksClock",
                method: "POST",
                dataType: "json",
                contentType: 'application/json',
                params: {
                    "sid": scopeClock.tcRefService.active.employee_sid ,
                    "opc1": opc-1,
                    "opc2": opc
                },
                headers: {
                    "accept": "application/json; charset=utf-8;",
                    "Access-Control-Allow-Origin": "*"
                }
            };
            $http(reqSettings).then(function (response) {
                console.log(response)
            });
        }else{
            scopeClock.clockIt();
        }*/

    }

}]);