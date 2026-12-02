function onChangeRemitoReferencia(element) {
var valor = element.value;
    var sid = obtenerSidDesdeUrl();
    if (!sid) {
      alert('No se pudo obtener el SID');
      return;
    }
    var url = '/api-arpis/Api.php?url=actualizarRemitoReferencia&sid=' + encodeURIComponent(sid) + '&vou_no_ref=' + encodeURIComponent(valor);
    fetch(url)
      .then(r => r.json())
      .then(data => {
        console.log('Respuesta: ' + data.msg);
      });
}


function obtenerSidDesdeUrl() {
   var url = window.location.href;
  // Busca /edit/ o /view/ seguido de números
  var match = url.match(/\/(edit|view)\/(\d+)/);
  return match ? match[2] : null;
}