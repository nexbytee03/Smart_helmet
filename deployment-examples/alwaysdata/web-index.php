<?php
// Alwaysdata terminates TLS at its trusted front-end proxy.
if (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') $_SERVER['HTTPS'] = 'on';
require '/home/nexbyte/helmet/private/environment.php';
require '/home/nexbyte/helmet/router.php';
