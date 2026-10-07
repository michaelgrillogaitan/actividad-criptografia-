<?php
// Dirección de eventos de Wompi: aquí avisa él mismo, de servidor a servidor, cada vez que un
// pago queda aprobado, rechazado o anulado, aunque el titular haya cerrado la pestaña.
// Es la que se registra en el panel de comercios de Wompi → Desarrolladores → «URL de eventos»
// (una para pruebas y otra para producción):  https://DOMINIO/habbit/routes/wompi_eventos.php
//
// No hay sesión ni token CSRF: quien llama es Wompi. Lo que protege la entrada es la firma
// del evento, que solo él puede calcular (WompiService::eventoValido()).
ini_set('session.use_cookies', '0');
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/WompiController.php';

(new WompiController())->evento();
