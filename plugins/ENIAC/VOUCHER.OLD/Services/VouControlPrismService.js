//* V.1.

var VouControlPrismService = ['$q', '$http', '$cookieStore', 'ModelService','ModelService2', 'prismSessionInfo','NotificationService','ResourceNotificationService','$state','$uibModal','DocumentPersistedData',
function ($q, $http, $cookieStore, ModelService,ModelService2, prismSessionInfo,NotificationService,ResourceNotificationService,$state,$uibModal,DocumentPersistedData) {

return {
	
	//***********************************************
	//BUSCA LA CANTIDAD DE ITEMS EN EL DOC Y VALIDA SI ALCANZO EL MAXIMO
	//***********************************************
	CheckIfDocHaveMaxItem: function(sid,proceso){
		var d 	= $q.defer();
		
		
		ModelService2.get('Receiving',{sid:sid,cols:'*'}).then(function(data){
			var thisDocument= data[0];
			if (thisDocument.voutype==1)
			{
				var TotalItems= thisDocument.lineitems;
				if (proceso=='I')
					TotalItems= TotalItems+1;
				var MaxLineBol = sessionStorage.getItem("PFCONTROL_MAXLINEBOL");
				var MaxLineOtr = sessionStorage.getItem("PFCONTROL_MAXLINEOT");
				
				if (TotalItems<=MaxLineOtr)
					d.resolve(false);
				else
					d.resolve(true);
			}
			else
				d.resolve(false);
			
			
		});
		
		
		return d.promise;
	},

	putItem:function(vousid,vouItem) {
		//var defered = $q.defer();
		//var promise = defered.promise;
		var d 	= $q.defer();
		var reqCambioCantidad ={};

		console.log("antes del itemNote1");
		if (vouItem.QTY > vouItem.ORIG_QTY)
		{
			console.log("dentro del if itemNote1");
			reqCambioCantidad = {
				url: "/api-tekappy/Api.php?url=getModificarCantidadASN",
				method: "POST",
				dataType: "json",
				params: {
							"vousid": vousid,
							"recvitem": vouItem.SID,
							"itemnote1": vouItem.QTY,
							"qty": vouItem.ORIG_QTY
						},
				headers: { "accept":"application/json, text/plain, version=2", "auth-session":sessionStorage.getItem("PRISMAUTH")}
				};
				console.log("saliendo del if itemNote1");
		}
		else
		{
			reqCambioCantidad = {
				url: "/api-tekappy/Api.php?url=getModificarCantidadASN",
				method: "POST",
				dataType: "json",
				params: {
							"vousid": vousid,
							"recvitem": vouItem.SID,
							"itemnote1": vouItem.QTY,
							"qty": vouItem.ORIG_QTY
						},
				headers: { "accept":"application/json, text/plain, version=2", "auth-session":sessionStorage.getItem("PRISMAUTH")}
				};
		}


		
		  
		  
			$http(reqCambioCantidad).then(function (responseCambioCantidad) 
			{
				if (responseCambioCantidad.status==200)
				{
					//return 'OK';
					d.resolve(true);
				}	
				else
				{
					//return '';
					d.resolve(false);
				}
	
			},function (error) {
				//return '';
				d.resolve(false);
			});

		  
			return d.promise;
		 
  
		  
  
	  }
	
};

}];


var app = window.angular.module('prismPluginsEniac.service.VouControlPrismService', [])
.service('VouControlPrismService', VouControlPrismService);

