<?php
// Alfonso Orozco 
// Licencia MIT
$cadena = "Tu cadena";
$hash = password_hash($cadena, PASSWORD_BCRYPT, ['cost' => 12]);

echo "El hash de tu cadena es " . $hash;
?>
