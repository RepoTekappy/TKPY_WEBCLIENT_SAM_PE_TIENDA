(function (window, angular) {
    'use strict';
    var prefix = 'prism.izipay.';
    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[c];
        });
    }
    function requestId(key) {
        var saved = window.localStorage.getItem(prefix + key);
        if (saved) return saved;
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        var id = Array.prototype.map.call(bytes, function (v) { return ('0' + v.toString(16)).slice(-2); }).join('');
        window.localStorage.setItem(prefix + key, id);
        return id;
    }
    function complete(key) {
        window.localStorage.removeItem(prefix + key);
        window.localStorage.removeItem(prefix + key + '.mode');
    }
    function paymentAttempt(documentSid, amount, mode) {
        mode = mode || 'pinpad';
        if (mode !== 'pinpad') throw new Error('Modalidad de pago inválida.');
        if (documentSid === undefined || documentSid === null ||
            !String(documentSid).trim() || /^(undefined|null)$/i.test(String(documentSid))) {
            throw new Error('No se identificó la venta de Prism. No se envió el pago.');
        }
        var sid = String(documentSid);
        var value = String(amount);
        if (!/^\d{1,10}(\.\d{1,2})?$/.test(value) || Number(value) <= 0) {
            throw new Error('Monto inválido. No se envió el pago.');
        }
        var key = 'payment-' + sid + '-' + value;
        var pending = window.localStorage.getItem(prefix + key);
        var previousMode = window.localStorage.getItem(prefix + key + '.mode') || 'card';
        if (pending && previousMode !== mode) {
            throw new Error('Existe un pago pendiente del flujo anterior. Verifique y concilie su resultado antes de continuar.');
        }
        window.localStorage.setItem(prefix + key + '.mode', mode);
        return Object.freeze({documentSid:sid, amount:amount, key:key, requestId:requestId(key),
            mode:mode, endpoint:'getIzipayPayment'});
    }
    function handleCancelResult(key, result) {
        // Keep approved and uncertain operations replayable; only a definitive
        // terminal rejection permits a new id on the next explicit user attempt.
        if (result && result.estado === 'error' && !result.indeterminado &&
            typeof result.response_code === 'string' && /^[0-9A-Za-z]{2}$/.test(result.response_code) &&
            result.response_code !== '00') complete(key);
    }
    function cancelWithPinpad($uibModal, $http, settings) {
        var modal = $uibModal.open({
            backdrop:'static', keyboard:false, animation:false,
            template:'<div class="modal-header"><h3 class="modal-title">Integración con el PINPAD</h3></div>' +
                '<div class="modal-body" role="status" aria-live="polite">' +
                '<p>Anulación IZIPAY en proceso.</p>' +
                '<p>Siga las instrucciones del PINPAD y espere la respuesta.</p></div>'
        });
        // Wait for the blocking window before sending; release it on either HTTP outcome.
        // Close this instance only, before the caller displays the result or prints.
        modal.result.then(angular.noop, angular.noop);
        return modal.opened.then(function () { return $http(settings); }).finally(function () {
            modal.close();
        });
    }
    function voucherHtml(data) {
        var imageUsed = false;
        var result = String(data.print_data || '').replace(/\r\n/g, '\r').replace(/\n/g, '\r')
            .split('\x0e').map(function (copy) {
                return '<section>' + copy.split('\r').map(function (line) {
                    if (line.indexOf('2\x1cB') === 0) {
                        imageUsed = true;
                        return '<img alt="Visa DCC" src="/plugins/izipay/DCCOK.BMP">';
                    }
                    if (line.indexOf('2\x1b') === 0) return '<div>&nbsp;</div>';
                    var format = line.charAt(0);
                    var content = /^[ABCD]/.test(line) ? line.substring(1) : line;
                    return '<div' + (format === 'B' || format === 'D' ? ' class="double"' : '') + '>' + (escapeHtml(content) || '&nbsp;') + '</div>';
                }).join('') + '</section>';
            }).join('');
        if (String(data.imagen_id) === '1' && !imageUsed) result += '<img alt="Visa DCC" src="/plugins/izipay/DCCOK.BMP">';
        return '<!doctype html><html><head><meta charset="utf-8"><title>Voucher IZIPAY</title><style>' +
            'body{font:12px monospace;width:78mm;margin:4mm auto;color:#000;background:white}' +
            'section{break-after:page;margin-bottom:8mm}section:last-of-type{break-after:auto}' +
            'section div{white-space:pre-wrap;overflow-wrap:anywhere}.double{font-size:24px}img{max-width:100%}' +
            '</style></head><body>' + result + '</body></html>';
    }
    function printVoucher(data) {
        if (!data || !data.print_data) return Promise.resolve(false);
        return window.fetch('/api-tekappy/Api.php?url=getPrintVoucherIzipay', {
            method:'POST', credentials:'same-origin',
            headers:{'Content-Type':'application/json', 'auth-session':window.sessionStorage.getItem('PRISMAUTH')},
            body:JSON.stringify({print_data:data.print_data, imagen_id:data.imagen_id || '0'})
        }).then(function (response) {
            if (!response.ok) throw new Error('No se pudo contactar con Api.php para imprimir.');
            return response.json();
        }).then(function (result) {
            if (result.estado !== 'ok') throw new Error(result.msg || 'No se confirmó la impresión.');
            return true;
        }).catch(function (error) {
            window.alert('IZIPAY: ' + error.message + ' El resultado de la transacción se conserva.');
            return false;
        });
    }
    window.IzipayPrism = {requestId:requestId, complete:complete, paymentAttempt:paymentAttempt, handleCancelResult:handleCancelResult, cancelWithPinpad:cancelWithPinpad, printVoucher:printVoucher, voucherHtml:voucherHtml};

    angular.module('prism.izipay', [])
        .controller('IzipayMenuController', ['$scope', '$uibModal', function ($scope, $uibModal) {
            $scope.openIzipay = function () {
                $uibModal.open({templateUrl:'/plugins/izipay/admin.htm', controller:'IzipayAdminController', backdrop:'static', keyboard:false});
            };
        }])
        .controller('IzipayAdminController', ['$scope', '$http', '$uibModalInstance', function ($scope, $http, modal) {
            $scope.form = {vouNo:'', lote:''};
            $scope.busy = false;
            $scope.closeStage = 0;
            $scope.operations = [
                {id:'Test', label:'Probar conexión'},
                {id:'Reimpresion', label:'Reimpresión de compra'},
                {id:'ReporteDetallado', label:'Reporte detallado'},
                {id:'ReporteTotales', label:'Reporte de totales'},
                {id:'ReimpresionLote', label:'Reimpresión de lote'}
            ];
            $scope.operation = $scope.operations[0];
            function execute(operation, closing) {
                if ($scope.busy) return;
                $scope.busy = true; $scope.message = ''; $scope.result = null;
                var input = angular.copy($scope.form);
                if (operation === 'Cierre') input.request_id = requestId('close');
                $http.post('/api-tekappy/Api.php?url=getIzipay' + operation, input, {
                    headers:{'auth-session':window.sessionStorage.getItem('PRISMAUTH')}
                }).then(function (response) {
                    var result = response.data;
                    if (result.estado !== 'ok') {
                        $scope.message = result.msg || 'Respuesta IZIPAY inválida.';
                        if (operation === 'Cierre' && !result.indeterminado) complete('close');
                        return;
                    }
                    $scope.result = result.msg;
                    $scope.message = 'Operación aprobada.';
                    if (closing && operation !== 'Cierre' && !result.msg.print_data) {
                        $scope.message = 'IZIPAY no devolvió el voucher. No se continúa el cierre.';
                        return;
                    }
                    if (closing) {
                        if (operation === 'Cierre') { complete('close'); $scope.closeStage = 0; }
                        // Reports advance only after Windows accepts the voucher in its print queue.
                    }
                    if (result.msg.print_data) return printVoucher(result.msg).then(function (printed) {
                        if (closing && operation !== 'Cierre' && printed) $scope.closeStage += 1;
                        if (!printed) $scope.message = 'Operación aprobada; impresión pendiente. Reimprima antes de continuar.';
                    });
                }, function () {
                    $scope.message = 'No se pudo confirmar la operación. Revise el terminal antes de repetirla.';
                }).finally(function () { $scope.busy = false; });
            }
            $scope.run = function () { execute($scope.operation.id, false); };
            $scope.print = function () { printVoucher($scope.result); };
            $scope.closeBatch = function () {
                var stages = ['ReporteDetalladoCierre', 'ReporteTotalesCierre', 'Cierre'];
                var prompts = ['¿Iniciar el cierre de lote con sus reportes?',
                    '¿El reporte detallado se imprimió correctamente? Continuar con totales.',
                    '¿El reporte de totales se imprimió correctamente? Confirmar cierre de lote.'];
                if (window.confirm(prompts[$scope.closeStage])) execute(stages[$scope.closeStage], true);
            };
            $scope.dcc = function () {
                $scope.message = 'Compra con DCC: inicie el pago con tarjeta desde la venta de Prism. IZIPAY ofrece la conversión en el pinpad para tarjetas elegibles; el pago queda asociado a la venta. No se realiza un cobro desde este menú.';
            };
            $scope.close = function () { if (!$scope.busy) modal.close(); };
        }]);
})(window, angular);
