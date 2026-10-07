<?php
// Aquí llega el navegador del titular de vuelta desde Wompi (o desde su banco), con ?id=…
//
// La cookie de sesión de Habbit es SameSite=Strict, así que en ESTA petición no viaja: el
// navegador no la manda cuando se llega desde otro sitio. Si config.php abriera una sesión
// normal, crearía una vacía y le mandaría al navegador una cookie nueva encima de la del
// titular: le cerraría la sesión justo al volver de pagar. Con las cookies de sesión
// apagadas, esta página ni lee ni toca la del usuario; el botón «Ir a mi estado de cuenta»
// ya es una navegación dentro de Habbit y ahí su sesión sigue como la dejó.
ini_set('session.use_cookies', '0');
ob_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../controllers/WompiController.php';

$ctrl = new WompiController();
$ctrl->retorno();
$ctrl->cerrarSesionTemporal();
