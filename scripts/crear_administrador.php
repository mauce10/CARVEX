<?php
/*
 * Ejecuta una sola vez desde terminal:
 * php scripts/crear_administrador.php
 * Luego elimina este archivo del servidor.
 */
require_once dirname(__DIR__) . '/app/bootstrap.php';

$nombreNegocio = 'Mi Papelería';
$nombreAdmin = 'Administrador CARVEX';
$correo = 'admin@carvex.local';

echo "Contraseña para el administrador: ";
$password = trim((string)fgets(STDIN));
if (strlen($password) < 12) {
    exit("Usa una contraseña de al menos 12 caracteres.\n");
}
$pdo = db();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("INSERT INTO negocios(nombre) VALUES (?)");
    $stmt->execute([$nombreNegocio]);
    $negocioId = (int)$pdo->lastInsertId();

    $role = $pdo->query("SELECT id_rol FROM roles WHERE nombre='Administrador'")->fetchColumn();
    $stmt = $pdo->prepare("INSERT INTO usuarios(id_negocio,id_rol,nombre,correo,password) VALUES (?,?,?,?,?)");
    $stmt->execute([$negocioId, $role, $nombreAdmin, $correo, password_hash($password, PASSWORD_DEFAULT)]);
    $pdo->commit();
    echo "Administrador creado.\nCorreo: {$correo}\nCambia el correo desde la base de datos antes de usarlo en producción.\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}
