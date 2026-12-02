prismApp.service('InvcSidService', function() {


    this.saveRef = function(cufe_ref, doc_ref, fecha_ref){
        try{
            console.log("antes de setear");
            sessionStorage.setItem("cufe_ref", cufe_ref);
            sessionStorage.setItem("doc_ref", doc_ref);
            sessionStorage.setItem("fecha_ref", fecha_ref);
            console.log("Valor guardado: " + sessionStorage.getItem("cufe_ref"));
            console.log("Valor guardado: " + sessionStorage.getItem("doc_ref"));
            console.log("Valor guardado: " + sessionStorage.getItem("fecha_ref"));
        }catch(err){
            console.log(err);
        }
        
    }

    this.getRefs = function(){
        return [sessionStorage.getItem("cufe_ref"), sessionStorage.getItem("doc_ref"), sessionStorage.getItem("fecha_ref")];
    }

    this.setInvcSid = function(valor){
        sessionStorage.setItem("invc_sid", valor)

        console.log("Valor guardado: " + sessionStorage.getItem("invc_sid"));
    }

    this.getInvcSid = function(){
        return sessionStorage.getItem("invc_sid");
    }

    this.clear = function()
    {
       
    }

});