prismApp.controller("TipoDeClock", ["$http", "$scope","NotificationService", "$timeout", "$rootScope", "ModelService", "Toast",function ($http, $scope, NotificationService,$timeout, $rootScope, ModelService, Toast) {

    $scope.ocultarDiv = function(){
        var divClock = document.getElementById("divClock");

        var reqSettings = {
            url: "/api-arpis/Api.php?url=getConfiguracion",
            method: "POST",
            dataType: "json",
            contentType: 'application/json',
            params: {
                "opc": "ACTIVAR_COLACION_CHECK",
            },
            headers: {
                "accept": "application/json; charset=utf-8;",
                "Access-Control-Allow-Origin": "*"
            }
        };
        $http(reqSettings).then(function (response) {
            try{
                var respuesta = response.data[0].ACTIVO;
            
                if(respuesta == 1 || respuesta == "1"){
                    divClock.style.display = "block";
                }else{
                    divClock.style.display = "none"
                }
            }catch(err){
                divClock.style.display = "none"
            }
            
            
        });
    }

     $scope.cambiarTipo = function(clock_type){
        console.log("Tipo de clock");
        console.log(clock_type);

        var scopeClock = angular.element(document.getElementById("clockItBtn")).scope()
        console.log(scopeClock);
        var tipoClock = angular.element("#tipoClock").val();
        console.log(tipoClock);

        var opc = 0;

        if(tipoClock == "entradaCol"){
            //scopeClock.tcRefService.active.event_type = 3;
            opc = 3;
        }else if(tipoClock == "salidaCol"){
            //scopeClock.tcRefService.active.event_type = 4;
            opc = 4;
        }        

        if(opc == 3 || opc == 4){
            var reqSettings = {
                url: "/api-arpis/Api.php?url=getChecksClock",
                method: "POST",
                dataType: "json",
                contentType: 'application/json',
                params: {
                    "sid": scopeClock.tcRefService.active.employee_sid,
                    "opc": opc,
                },
                headers: {
                    "accept": "application/json; charset=utf-8;",
                    "Access-Control-Allow-Origin": "*"
                }
            };

            $http(reqSettings).then(function (response) {
                if(response.data.estado == "error"){
                    Toast.Error( "Error", response.data.msg);
                }else{
                    scopeClock.tcRefService.active.event_type = opc;
                    scopeClock.clockIt();
                }
            })
        }else{
            var reqSettings = {
                url: "/api-arpis/Api.php?url=getChecksHoy",
                method: "POST",
                dataType: "json",
                contentType: 'application/json',
                params: {
                    "sid": scopeClock.tcRefService.active.employee_sid,
                    "opc": clock_type,
                },
                headers: {
                    "accept": "application/json; charset=utf-8;",
                    "Access-Control-Allow-Origin": "*"
                }
            };

            $http(reqSettings).then(function (response) {
                if(response.data.estado == "error"){
                    Toast.Error( "Error", response.data.msg);
                }else{
                    scopeClock.clockIt();
                }
            })
        }     

    }

}]);