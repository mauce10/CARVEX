
<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';

// =====================================================
// 1. CONFIGURACIÓN GENERAL
// =====================================================

$page = isset($_GET['page'])
    ? (string)$_GET['page']
    : (current_user() ? 'dashboard' : 'login');

$user = current_user();

function carvex_numero($valor)
{
    return number_format((float)$valor, 2, ',', '.');
}

function carvex_dinero($valor)
{
    return '$' . number_format((float)$valor, 2, ',', '.');
}

function carvex_redirigir($url)
{
    header('Location: ' . $url);
    exit;
}

// =====================================================
// 2. CERRAR SESIÓN
// =====================================================

if ($page === 'logout') {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
    carvex_redirigir('index.php?page=login');
}

// =====================================================
// 3. PROTECCIÓN DE PÁGINAS
// =====================================================

if ($page !== 'login' && !$user) {
    carvex_redirigir('index.php?page=login');
}

// =====================================================
// 4. INICIO DE SESIÓN
// =====================================================

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $sql = "SELECT
                u.id_usuario,
                u.id_negocio,
                u.nombre,
                u.correo,
                u.password,
                r.nombre AS rol
            FROM usuarios u
            INNER JOIN roles r ON r.id_rol = u.id_rol
            INNER JOIN negocios n ON n.id_negocio = u.id_negocio
            WHERE u.correo = :correo
              AND u.estado = 'activo'
              AND n.estado = 'activo'
            LIMIT 1";

    $stmt = db()->prepare($sql);
    $stmt->execute(['correo' => $email]);
    $loggedUser = $stmt->fetch();

    if ($loggedUser && password_verify($password, $loggedUser['password'])) {
        session_regenerate_id(true);
        unset($loggedUser['password']);
        $_SESSION['user'] = $loggedUser;

        carvex_redirigir('index.php?page=dashboard');
    }

    flash('Correo o contraseña incorrectos.', 'error');
    carvex_redirigir('index.php?page=login');
}

$user = current_user();
$negocio = $user ? (int)$user['id_negocio'] : 0;

// =====================================================
// 5. PROCESAR CATEGORÍAS
// =====================================================

if ($page === 'categorias' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $accion = (string)($_POST['accion'] ?? '');
    $nombre = trim((string)($_POST['nombre'] ?? ''));
    $id = filter_var($_POST['id_categoria'] ?? null, FILTER_VALIDATE_INT);

    try {
        if ($accion === 'crear' || $accion === 'editar') {
            if ($nombre === '' || strlen($nombre) > 100) {
                throw new Exception('El nombre debe tener entre 1 y 100 caracteres.');
            }

            $sql = "SELECT id_categoria FROM categorias
                    WHERE id_negocio = :negocio AND nombre = :nombre";

            $params = ['negocio' => $negocio, 'nombre' => $nombre];

            if ($accion === 'editar') {
                if (!$id) {
                    throw new Exception('Categoría no válida.');
                }

                $sql .= " AND id_categoria <> :id";
                $params['id'] = $id;
            }

            $stmt = db()->prepare($sql . " LIMIT 1");
            $stmt->execute($params);

            if ($stmt->fetch()) {
                throw new Exception('Ya existe una categoría con ese nombre.');
            }

            if ($accion === 'crear') {
                $stmt = db()->prepare(
                    "INSERT INTO categorias (id_negocio, nombre)
                     VALUES (:negocio, :nombre)"
                );

                $stmt->execute([
                    'negocio' => $negocio,
                    'nombre' => $nombre
                ]);

                flash('Categoría registrada correctamente.');
            } else {
                $stmt = db()->prepare(
                    "UPDATE categorias SET nombre = :nombre
                     WHERE id_categoria = :id AND id_negocio = :negocio"
                );

                $stmt->execute([
                    'nombre' => $nombre,
                    'id' => $id,
                    'negocio' => $negocio
                ]);

                flash('Categoría actualizada correctamente.');
            }

        } elseif ($accion === 'eliminar') {
            if (!$id) {
                throw new Exception('Categoría no válida.');
            }

            $stmt = db()->prepare(
                "SELECT COUNT(*) FROM productos
                 WHERE id_categoria = :id AND id_negocio = :negocio"
            );

            $stmt->execute(['id' => $id, 'negocio' => $negocio]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception('La categoría tiene productos asociados.');
            }

            $stmt = db()->prepare(
                "DELETE FROM categorias
                 WHERE id_categoria = :id AND id_negocio = :negocio"
            );

            $stmt->execute(['id' => $id, 'negocio' => $negocio]);
            flash('Categoría eliminada correctamente.');

        } else {
            throw new Exception('Operación no válida.');
        }

    } catch (PDOException $e) {
        flash('Error de base de datos al procesar la categoría.', 'error');
    } catch (Exception $e) {
        flash($e->getMessage(), 'error');
    }

    carvex_redirigir('index.php?page=categorias');
}

// =====================================================
// 6. PROCESAR CLIENTES
// =====================================================

if ($page === 'clientes' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $accion = (string)($_POST['accion'] ?? '');
    $id = filter_var($_POST['id_cliente'] ?? null, FILTER_VALIDATE_INT);

    $nombre = trim((string)($_POST['nombre'] ?? ''));
    $documento = trim((string)($_POST['documento'] ?? ''));
    $telefono = trim((string)($_POST['telefono'] ?? ''));
    $correo = trim((string)($_POST['correo'] ?? ''));
    $direccion = trim((string)($_POST['direccion'] ?? ''));

    try {
        if ($accion === 'crear' || $accion === 'editar') {
            if (
                $nombre === '' ||
                strlen($nombre) > 150 ||
                strlen($documento) > 30 ||
                strlen($telefono) > 30 ||
                strlen($correo) > 150 ||
                strlen($direccion) > 200
            ) {
                throw new Exception('Verifica los datos del cliente.');
            }

            if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('El correo electrónico no es válido.');
            }

            if ($accion === 'crear') {
                $stmt = db()->prepare(
                    "INSERT INTO clientes
                    (id_negocio, nombre, documento, telefono, correo, direccion)
                    VALUES
                    (:negocio, :nombre, :documento, :telefono, :correo, :direccion)"
                );

                $stmt->execute([
                    'negocio' => $negocio,
                    'nombre' => $nombre,
                    'documento' => $documento ?: null,
                    'telefono' => $telefono ?: null,
                    'correo' => $correo ?: null,
                    'direccion' => $direccion ?: null
                ]);

                flash('Cliente registrado correctamente.');

            } else {
                if (!$id) {
                    throw new Exception('Cliente no válido.');
                }

                $stmt = db()->prepare(
                    "UPDATE clientes SET
                        nombre = :nombre,
                        documento = :documento,
                        telefono = :telefono,
                        correo = :correo,
                        direccion = :direccion
                     WHERE id_cliente = :id AND id_negocio = :negocio"
                );

                $stmt->execute([
                    'nombre' => $nombre,
                    'documento' => $documento ?: null,
                    'telefono' => $telefono ?: null,
                    'correo' => $correo ?: null,
                    'direccion' => $direccion ?: null,
                    'id' => $id,
                    'negocio' => $negocio
                ]);

                flash('Cliente actualizado correctamente.');
            }

        } elseif ($accion === 'eliminar') {
            if (!$id) {
                throw new Exception('Cliente no válido.');
            }

            $stmt = db()->prepare(
                "SELECT COUNT(*) FROM ventas
                 WHERE id_cliente = :id AND id_negocio = :negocio"
            );

            $stmt->execute(['id' => $id, 'negocio' => $negocio]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception('No puedes eliminar un cliente con ventas asociadas.');
            }

            $stmt = db()->prepare(
                "DELETE FROM clientes
                 WHERE id_cliente = :id AND id_negocio = :negocio"
            );

            $stmt->execute(['id' => $id, 'negocio' => $negocio]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('No se encontró el cliente.');
            }

            flash('Cliente eliminado correctamente.');

        } else {
            throw new Exception('Operación no válida.');
        }

    } catch (PDOException $e) {
        flash('No se pudo procesar el cliente. Comprueba sus relaciones.', 'error');
    } catch (Exception $e) {
        flash($e->getMessage(), 'error');
    }

    carvex_redirigir('index.php?page=clientes');
}

// =====================================================
// 7. REGISTRAR PRODUCTOS
// =====================================================

if ($page === 'productos' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $nombre = trim((string)($_POST['nombre'] ?? ''));
    $codigo = trim((string)($_POST['codigo'] ?? ''));
    $descripcion = trim((string)($_POST['descripcion'] ?? ''));

    $compra = trim((string)($_POST['precio_compra'] ?? ''));
    $venta = trim((string)($_POST['precio_venta'] ?? ''));

    $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);
    $minimo = filter_var($_POST['stock_minimo'] ?? null, FILTER_VALIDATE_INT);

    $categoria = filter_var($_POST['id_categoria'] ?? '', FILTER_VALIDATE_INT);

    if ($categoria === false || $categoria === 0) {
        $categoria = null;
    }

    if (
        $nombre === '' ||
        strlen($nombre) > 150 ||
        strlen($codigo) > 60 ||
        $compra === '' ||
        $venta === '' ||
        !is_numeric($compra) ||
        !is_numeric($venta) ||
        (float)$compra < 0 ||
        (float)$venta < 0 ||
        (float)$compra > 9999999999.99 ||
        (float)$venta > 9999999999.99 ||
        $stock === false || $stock === null || $stock < 0 ||
        $minimo === false || $minimo === null || $minimo < 0
    ) {
        flash('Verifica los datos del producto.', 'error');
        carvex_redirigir('index.php?page=productos');
    }

    try {
        if ($categoria !== null) {
            $stmt = db()->prepare(
                "SELECT id_categoria FROM categorias
                 WHERE id_categoria = :id AND id_negocio = :negocio"
            );

            $stmt->execute(['id' => $categoria, 'negocio' => $negocio]);

            if (!$stmt->fetch()) {
                throw new Exception('La categoría seleccionada no es válida.');
            }
        }

        $stmt = db()->prepare(
            "INSERT INTO productos (
                id_negocio, id_categoria, codigo, nombre, descripcion,
                precio_compra, precio_venta, stock, stock_minimo, estado
            ) VALUES (
                :negocio, :categoria, :codigo, :nombre, :descripcion,
                :compra, :venta, :stock, :minimo, 'activo'
            )"
        );

        $stmt->execute([
            'negocio' => $negocio,
            'categoria' => $categoria,
            'codigo' => $codigo ?: null,
            'nombre' => $nombre,
            'descripcion' => $descripcion ?: null,
            'compra' => $compra,
            'venta' => $venta,
            'stock' => $stock,
            'minimo' => $minimo
        ]);

        flash('Producto registrado correctamente.');

    } catch (PDOException $e) {
        flash('No se pudo registrar el producto. Comprueba si el código ya existe.', 'error');
    } catch (Exception $e) {
        flash($e->getMessage(), 'error');
    }

    carvex_redirigir('index.php?page=productos');
}

// =====================================================
// 8. PROCESAR CAJA
// =====================================================

if ($page === 'caja' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $accion = (string)($_POST['accion'] ?? '');
    $pdo = db();

    try {
        // ABRIR CAJA
        if ($accion === 'abrir') {
            $saldo = trim((string)($_POST['saldo_inicial'] ?? ''));

            if ($saldo === '' || !is_numeric($saldo) || (float)$saldo < 0) {
                throw new Exception('El saldo inicial no es válido.');
            }

            if ((float)$saldo > 9999999999.99) {
                throw new Exception('El saldo inicial supera el límite permitido.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id_caja FROM cajas
                 WHERE id_negocio = :negocio
                   AND estado = 'abierta'
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute(['negocio' => $negocio]);

            if ($stmt->fetch()) {
                throw new Exception('Ya existe una caja abierta para este negocio.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO cajas (
                    id_negocio, id_usuario, saldo_inicial,
                    total_ingresos, total_egresos, estado
                ) VALUES (
                    :negocio, :usuario, :saldo, 0, 0, 'abierta'
                )"
            );

            $stmt->execute([
                'negocio' => $negocio,
                'usuario' => (int)$user['id_usuario'],
                'saldo' => $saldo
            ]);

            $pdo->commit();
            flash('Caja abierta correctamente.');

        // REGISTRAR INGRESO O EGRESO MANUAL
        } elseif ($accion === 'movimiento') {
            $tipo = (string)($_POST['tipo'] ?? '');
            $concepto = trim((string)($_POST['concepto'] ?? ''));
            $valor = trim((string)($_POST['valor'] ?? ''));
            $observacion = trim((string)($_POST['observacion'] ?? ''));

            if (!in_array($tipo, ['ingreso', 'egreso'], true)) {
                throw new Exception('Tipo de movimiento no válido.');
            }

            if (
                $concepto === '' ||
                strlen($concepto) > 200 ||
                $valor === '' ||
                !is_numeric($valor) ||
                (float)$valor <= 0 ||
                (float)$valor > 9999999999.99
            ) {
                throw new Exception('Verifica el concepto y el valor del movimiento.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT id_caja
                 FROM cajas
                 WHERE id_negocio = :negocio
                   AND estado = 'abierta'
                 ORDER BY id_caja DESC
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute(['negocio' => $negocio]);
            $caja = $stmt->fetch();

            if (!$caja) {
                throw new Exception('Debes abrir una caja antes de registrar movimientos.');
            }

            $idCaja = (int)$caja['id_caja'];

            $stmt = $pdo->prepare(
                "INSERT INTO movimientos_caja (
                    id_negocio, id_caja, id_usuario,
                    tipo, concepto, valor, observacion
                ) VALUES (
                    :negocio, :caja, :usuario,
                    :tipo, :concepto, :valor, :observacion
                )"
            );

            $stmt->execute([
                'negocio' => $negocio,
                'caja' => $idCaja,
                'usuario' => (int)$user['id_usuario'],
                'tipo' => $tipo,
                'concepto' => $concepto,
                'valor' => $valor,
                'observacion' => $observacion ?: null
            ]);

            if ($tipo === 'ingreso') {
                $sql = "UPDATE cajas
                        SET total_ingresos = total_ingresos + :valor
                        WHERE id_caja = :caja AND id_negocio = :negocio";
            } else {
                $sql = "UPDATE cajas
                        SET total_egresos = total_egresos + :valor
                        WHERE id_caja = :caja AND id_negocio = :negocio";
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                'valor' => $valor,
                'caja' => $idCaja,
                'negocio' => $negocio
            ]);

            $pdo->commit();
            flash('Movimiento de caja registrado correctamente.');

        // CERRAR CAJA
        } elseif ($accion === 'cerrar') {
            $saldoFinal = trim((string)($_POST['saldo_final'] ?? ''));

            if (
                $saldoFinal === '' ||
                !is_numeric($saldoFinal) ||
                (float)$saldoFinal < 0 ||
                (float)$saldoFinal > 9999999999.99
            ) {
                throw new Exception('El dinero contado no es válido.');
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT *
                 FROM cajas
                 WHERE id_negocio = :negocio
                   AND estado = 'abierta'
                 ORDER BY id_caja DESC
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->execute(['negocio' => $negocio]);
            $caja = $stmt->fetch();

            if (!$caja) {
                throw new Exception('No hay una caja abierta para cerrar.');
            }

            $esperado = round(
                (float)$caja['saldo_inicial'] +
                (float)$caja['total_ingresos'] -
                (float)$caja['total_egresos'],
                2
            );

            $diferencia = round((float)$saldoFinal - $esperado, 2);

            $stmt = $pdo->prepare(
                "UPDATE cajas SET
                    saldo_final = :final,
                    diferencia = :diferencia,
                    fecha_cierre = NOW(),
                    estado = 'cerrada'
                 WHERE id_caja = :id
                   AND id_negocio = :negocio
                   AND estado = 'abierta'"
            );

            $stmt->execute([
                'final' => $saldoFinal,
                'diferencia' => $diferencia,
                'id' => (int)$caja['id_caja'],
                'negocio' => $negocio
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new Exception('No fue posible cerrar la caja.');
            }

            $pdo->commit();

            flash(
                'Caja cerrada. Efectivo esperado: ' .
                carvex_dinero($esperado) .
                '. Diferencia: ' . carvex_dinero($diferencia)
            );

        } else {
            throw new Exception('Acción de caja no válida.');
        }

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash('Error de base de datos al procesar la caja.', 'error');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash($e->getMessage(), 'error');
    }

    carvex_redirigir('index.php?page=caja');
}

// =====================================================
// 9. PROCESAR VENTAS
// =====================================================

if ($page === 'ventas' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $accionVenta = (string)($_POST['accion'] ?? '');
    $pdo = db();

    try {
        if ($accionVenta === 'crear') {
            $idCliente = filter_var(
                $_POST['id_cliente'] ?? '',
                FILTER_VALIDATE_INT
            );

            if ($idCliente === false || $idCliente === 0) {
                $idCliente = null;
            }

            $metodoPago = trim((string)($_POST['metodo_pago'] ?? ''));

            $metodosPermitidos = [
                'efectivo',
                'transferencia',
                'tarjeta',
                'otro'
            ];

            if (!in_array($metodoPago, $metodosPermitidos, true)) {
                throw new Exception('Selecciona un método de pago válido.');
            }

            $descuentoEntrada = trim((string)($_POST['descuento'] ?? '0'));

            if (
                $descuentoEntrada === '' ||
                !is_numeric($descuentoEntrada) ||
                (float)$descuentoEntrada < 0 ||
                (float)$descuentoEntrada > 9999999999.99
            ) {
                throw new Exception('El descuento no es válido.');
            }

            $descuento = round((float)$descuentoEntrada, 2);

            $ids = $_POST['productos'] ?? [];
            $cantidades = $_POST['cantidades'] ?? [];

            if (
                !is_array($ids) ||
                !is_array($cantidades) ||
                count($ids) === 0 ||
                count($ids) !== count($cantidades)
            ) {
                throw new Exception('Agrega al menos un producto.');
            }

            $carrito = [];

            foreach ($ids as $i => $entrada) {
                $idProducto = filter_var($entrada, FILTER_VALIDATE_INT);
                $cantidad = filter_var(
                    $cantidades[$i] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    !$idProducto ||
                    $cantidad === false ||
                    $cantidad === null ||
                    $cantidad < 1 ||
                    $cantidad > 100000
                ) {
                    throw new Exception('Verifica los productos y cantidades.');
                }

                if (!isset($carrito[$idProducto])) {
                    $carrito[$idProducto] = 0;
                }

                $carrito[$idProducto] += $cantidad;

                if ($carrito[$idProducto] > 100000) {
                    throw new Exception('Cantidad demasiado alta.');
                }
            }

            if ($idCliente !== null) {
                $stmt = $pdo->prepare(
                    "SELECT id_cliente FROM clientes
                     WHERE id_cliente = :id AND id_negocio = :negocio"
                );

                $stmt->execute(['id' => $idCliente, 'negocio' => $negocio]);

                if (!$stmt->fetch()) {
                    throw new Exception('El cliente seleccionado no es válido.');
                }
            }

            ksort($carrito);
            $pdo->beginTransaction();

            try {
                // Para ventas en efectivo debe existir una caja abierta.
                $cajaAbierta = null;

                if ($metodoPago === 'efectivo') {
                    $stmt = $pdo->prepare(
                        "SELECT id_caja
                         FROM cajas
                         WHERE id_negocio = :negocio
                           AND estado = 'abierta'
                         ORDER BY id_caja DESC
                         LIMIT 1
                         FOR UPDATE"
                    );

                    $stmt->execute(['negocio' => $negocio]);
                    $cajaAbierta = $stmt->fetch();

                    if (!$cajaAbierta) {
                        throw new Exception(
                            'No puedes registrar una venta en efectivo porque no hay una caja abierta. Abre la caja primero.'
                        );
                    }
                }

                $productosVenta = [];
                $subtotal = 0;

                foreach ($carrito as $idProducto => $cantidad) {
                    $stmt = $pdo->prepare(
                        "SELECT id_producto, nombre, precio_venta, stock, estado
                         FROM productos
                         WHERE id_producto = :id
                           AND id_negocio = :negocio
                         FOR UPDATE"
                    );

                    $stmt->execute([
                        'id' => $idProducto,
                        'negocio' => $negocio
                    ]);

                    $producto = $stmt->fetch();

                    if (!$producto) {
                        throw new Exception('Uno de los productos no existe.');
                    }

                    if ($producto['estado'] !== 'activo') {
                        throw new Exception('El producto está inactivo: ' . $producto['nombre']);
                    }

                    if ((int)$producto['stock'] < $cantidad) {
                        throw new Exception(
                            'Stock insuficiente para ' . $producto['nombre'] .
                            '. Disponible: ' . (int)$producto['stock']
                        );
                    }

                    $precio = round((float)$producto['precio_venta'], 2);
                    $importe = round($precio * $cantidad, 2);
                    $subtotal = round($subtotal + $importe, 2);

                    $productosVenta[] = [
                        'id_producto' => (int)$producto['id_producto'],
                        'nombre' => $producto['nombre'],
                        'cantidad' => $cantidad,
                        'precio' => $precio,
                        'subtotal' => $importe
                    ];
                }

                if ($descuento > $subtotal) {
                    throw new Exception('El descuento no puede superar el subtotal.');
                }

                $total = round($subtotal - $descuento, 2);

                $stmt = $pdo->prepare(
                    "INSERT INTO ventas (
                        id_negocio, id_usuario, id_cliente,
                        subtotal, descuento, total, metodo_pago, estado
                    ) VALUES (
                        :negocio, :usuario, :cliente,
                        :subtotal, :descuento, :total, :metodo, 'pagada'
                    )"
                );

                $stmt->execute([
                    'negocio' => $negocio,
                    'usuario' => (int)$user['id_usuario'],
                    'cliente' => $idCliente,
                    'subtotal' => $subtotal,
                    'descuento' => $descuento,
                    'total' => $total,
                    'metodo' => $metodoPago
                ]);

                $idVenta = (int)$pdo->lastInsertId();

                foreach ($productosVenta as $item) {
                    $stmt = $pdo->prepare(
                        "INSERT INTO detalle_ventas (
                            id_negocio, id_venta, id_producto,
                            cantidad, precio_unitario, subtotal
                        ) VALUES (
                            :negocio, :venta, :producto,
                            :cantidad, :precio, :subtotal
                        )"
                    );

                    $stmt->execute([
                        'negocio' => $negocio,
                        'venta' => $idVenta,
                        'producto' => $item['id_producto'],
                        'cantidad' => $item['cantidad'],
                        'precio' => $item['precio'],
                        'subtotal' => $item['subtotal']
                    ]);

                    $stmt = $pdo->prepare(
                        "UPDATE productos
                         SET stock = stock - :cantidad
                         WHERE id_producto = :id
                           AND id_negocio = :negocio
                           AND stock >= :validacion"
                    );

                    $stmt->execute([
                        'cantidad' => $item['cantidad'],
                        'id' => $item['id_producto'],
                        'negocio' => $negocio,
                        'validacion' => $item['cantidad']
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('No se pudo actualizar el inventario.');
                    }
                }

                // Registrar automáticamente el ingreso de efectivo.
                if ($metodoPago === 'efectivo') {
                    $idCaja = (int)$cajaAbierta['id_caja'];

                    $stmt = $pdo->prepare(
                        "INSERT INTO movimientos_caja (
                            id_negocio, id_caja, id_usuario,
                            tipo, concepto, valor, observacion
                        ) VALUES (
                            :negocio, :caja, :usuario,
                            'ingreso', :concepto, :valor, :observacion
                        )"
                    );

                    $stmt->execute([
                        'negocio' => $negocio,
                        'caja' => $idCaja,
                        'usuario' => (int)$user['id_usuario'],
                        'concepto' => 'Venta #' . $idVenta,
                        'valor' => $total,
                        'observacion' => 'Ingreso automático por venta en efectivo.'
                    ]);

                    $stmt = $pdo->prepare(
                        "UPDATE cajas
                         SET total_ingresos = total_ingresos + :valor
                         WHERE id_caja = :caja
                           AND id_negocio = :negocio
                           AND estado = 'abierta'"
                    );

                    $stmt->execute([
                        'valor' => $total,
                        'caja' => $idCaja,
                        'negocio' => $negocio
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('No se pudo actualizar el saldo de caja.');
                    }
                }

                $pdo->commit();

                flash(
                    'Venta #' . $idVenta . ' registrada correctamente. Total: ' .
                    carvex_dinero($total)
                );

                carvex_redirigir('index.php?page=ventas&ver=' . $idVenta);

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

        } elseif ($accionVenta === 'anular') {
            $idVenta = filter_var(
                $_POST['id_venta'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$idVenta) {
                throw new Exception('La venta seleccionada no es válida.');
            }

            $pdo->beginTransaction();

            try {
                $stmt = $pdo->prepare(
                    "SELECT id_venta, estado, metodo_pago
                     FROM ventas
                     WHERE id_venta = :id
                       AND id_negocio = :negocio
                     FOR UPDATE"
                );

                $stmt->execute(['id' => $idVenta, 'negocio' => $negocio]);
                $venta = $stmt->fetch();

                if (!$venta) {
                    throw new Exception('No se encontró la venta.');
                }

                if ($venta['estado'] !== 'pagada') {
                    throw new Exception('Solo se pueden anular ventas pagadas.');
                }

                // Si es efectivo, localizar y revertir su movimiento.
                if ($venta['metodo_pago'] === 'efectivo') {
                    $stmt = $pdo->prepare(
                        "SELECT
                            m.id_movimiento,
                            m.id_caja,
                            m.valor,
                            c.estado AS estado_caja
                         FROM movimientos_caja m
                         INNER JOIN cajas c
                            ON c.id_caja = m.id_caja
                           AND c.id_negocio = m.id_negocio
                         WHERE m.id_negocio = :negocio
                           AND m.tipo = 'ingreso'
                           AND m.concepto = :concepto
                         LIMIT 1
                         FOR UPDATE"
                    );

                    $stmt->execute([
                        'negocio' => $negocio,
                        'concepto' => 'Venta #' . $idVenta
                    ]);

                    $movimiento = $stmt->fetch();

                    if (!$movimiento) {
                        throw new Exception(
                            'No se encontró el ingreso de caja de esta venta. No se anuló la operación.'
                        );
                    }

                    if ($movimiento['estado_caja'] !== 'abierta') {
                        throw new Exception(
                            'La caja donde se registró esta venta ya está cerrada. No se puede anular automáticamente.'
                        );
                    }

                    $stmt = $pdo->prepare(
                        "DELETE FROM movimientos_caja
                         WHERE id_movimiento = :id
                           AND id_negocio = :negocio"
                    );

                    $stmt->execute([
                        'id' => (int)$movimiento['id_movimiento'],
                        'negocio' => $negocio
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('No se pudo revertir el ingreso de caja.');
                    }

                    $stmt = $pdo->prepare(
                        "UPDATE cajas
                         SET total_ingresos = total_ingresos - :valor
                         WHERE id_caja = :caja
                           AND id_negocio = :negocio
                           AND estado = 'abierta'
                           AND total_ingresos >= :validacion"
                    );

                    $stmt->execute([
                        'valor' => $movimiento['valor'],
                        'caja' => (int)$movimiento['id_caja'],
                        'negocio' => $negocio,
                        'validacion' => $movimiento['valor']
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('No se pudo actualizar el total de ingresos de caja.');
                    }
                }

                $stmt = $pdo->prepare(
                    "SELECT id_producto, cantidad
                     FROM detalle_ventas
                     WHERE id_venta = :venta
                       AND id_negocio = :negocio"
                );

                $stmt->execute([
                    'venta' => $idVenta,
                    'negocio' => $negocio
                ]);

                $detalles = $stmt->fetchAll();

                if (!$detalles) {
                    throw new Exception('La venta no tiene detalles.');
                }

                foreach ($detalles as $detalle) {
                    $stmt = $pdo->prepare(
                        "UPDATE productos
                         SET stock = stock + :cantidad
                         WHERE id_producto = :producto
                           AND id_negocio = :negocio"
                    );

                    $stmt->execute([
                        'cantidad' => (int)$detalle['cantidad'],
                        'producto' => (int)$detalle['id_producto'],
                        'negocio' => $negocio
                    ]);

                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('No se pudo devolver un producto al inventario.');
                    }
                }

                $stmt = $pdo->prepare(
                    "UPDATE ventas
                     SET estado = 'anulada'
                     WHERE id_venta = :id
                       AND id_negocio = :negocio
                       AND estado = 'pagada'"
                );

                $stmt->execute([
                    'id' => $idVenta,
                    'negocio' => $negocio
                ]);

                if ($stmt->rowCount() !== 1) {
                    throw new Exception('No se pudo anular la venta.');
                }

                $pdo->commit();

                flash('Venta anulada. Se actualizó el inventario y, si correspondía, la caja.');

                carvex_redirigir('index.php?page=ventas');

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

        } else {
            throw new Exception('Acción de venta no válida.');
        }

    } catch (PDOException $e) {
        flash('Error de base de datos al procesar la venta. No se aplicaron los cambios.', 'error');
    } catch (Exception $e) {
        flash($e->getMessage(), 'error');
    }

    carvex_redirigir('index.php?page=ventas');
}

// =====================================================
// 10. CONSULTAS GENERALES
// =====================================================

$categorias = [];
$productos = [];
$clientes = [];
$productosVenta = [];
$clientesVenta = [];
$ventas = [];
$detalleVenta = [];
$ventaConsultada = null;

if ($user) {
    $stmt = db()->prepare(
        "SELECT id_categoria, nombre
         FROM categorias
         WHERE id_negocio = :negocio
         ORDER BY nombre ASC"
    );

    $stmt->execute(['negocio' => $negocio]);
    $categorias = $stmt->fetchAll();
}

// PRODUCTOS
if ($page === 'productos') {
    $stmt = db()->prepare(
        "SELECT p.*, c.nombre AS categoria
         FROM productos p
         LEFT JOIN categorias c
           ON c.id_categoria = p.id_categoria
          AND c.id_negocio = p.id_negocio
         WHERE p.id_negocio = :negocio
         ORDER BY p.id_producto DESC"
    );

    $stmt->execute(['negocio' => $negocio]);
    $productos = $stmt->fetchAll();
}

// CLIENTES
$busquedaClientes = '';

if ($page === 'clientes') {
    $busquedaClientes = trim((string)($_GET['buscar'] ?? ''));

    $sql = "SELECT id_cliente, nombre, documento, telefono, correo, direccion
            FROM clientes
            WHERE id_negocio = :negocio";

    $params = ['negocio' => $negocio];

    if ($busquedaClientes !== '') {
        $sql .= " AND (
            nombre LIKE :nombre OR documento LIKE :documento
            OR telefono LIKE :telefono OR correo LIKE :correo
        )";

        $termino = '%' . $busquedaClientes . '%';

        $params['nombre'] = $termino;
        $params['documento'] = $termino;
        $params['telefono'] = $termino;
        $params['correo'] = $termino;
    }

    $sql .= " ORDER BY id_cliente DESC";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $clientes = $stmt->fetchAll();
}

// VENTAS
if ($page === 'ventas') {
    $stmt = db()->prepare(
        "SELECT id_producto, codigo, nombre, precio_venta, stock
         FROM productos
         WHERE id_negocio = :negocio
           AND estado = 'activo'
           AND stock > 0
         ORDER BY nombre ASC"
    );

    $stmt->execute(['negocio' => $negocio]);
    $productosVenta = $stmt->fetchAll();

    $stmt = db()->prepare(
        "SELECT id_cliente, nombre, documento
         FROM clientes
         WHERE id_negocio = :negocio
         ORDER BY nombre ASC"
    );

    $stmt->execute(['negocio' => $negocio]);
    $clientesVenta = $stmt->fetchAll();

    $stmt = db()->prepare(
        "SELECT v.*, c.nombre AS cliente
         FROM ventas v
         LEFT JOIN clientes c
           ON c.id_cliente = v.id_cliente
          AND c.id_negocio = v.id_negocio
         WHERE v.id_negocio = :negocio
         ORDER BY v.id_venta DESC
         LIMIT 100"
    );

    $stmt->execute(['negocio' => $negocio]);
    $ventas = $stmt->fetchAll();

    $idVerVenta = filter_var($_GET['ver'] ?? null, FILTER_VALIDATE_INT);

    if ($idVerVenta) {
        $stmt = db()->prepare(
            "SELECT v.*, c.nombre AS cliente, u.nombre AS vendedor
             FROM ventas v
             LEFT JOIN clientes c
               ON c.id_cliente = v.id_cliente
              AND c.id_negocio = v.id_negocio
             LEFT JOIN usuarios u
               ON u.id_usuario = v.id_usuario
              AND u.id_negocio = v.id_negocio
             WHERE v.id_venta = :id
               AND v.id_negocio = :negocio
             LIMIT 1"
        );

        $stmt->execute([
            'id' => $idVerVenta,
            'negocio' => $negocio
        ]);

        $ventaConsultada = $stmt->fetch();

        if ($ventaConsultada) {
            $stmt = db()->prepare(
                "SELECT d.cantidad, d.precio_unitario, d.subtotal,
                        p.nombre AS producto, p.codigo
                 FROM detalle_ventas d
                 INNER JOIN productos p
                   ON p.id_producto = d.id_producto
                  AND p.id_negocio = d.id_negocio
                 WHERE d.id_venta = :venta
                   AND d.id_negocio = :negocio
                 ORDER BY d.id_detalle ASC"
            );

            $stmt->execute([
                'venta' => $idVerVenta,
                'negocio' => $negocio
            ]);

            $detalleVenta = $stmt->fetchAll();
        }
    }
}

// =====================================================
// 11. CONSULTAS DEL MÓDULO CAJA
// =====================================================

$cajaAbierta = null;
$movimientosCaja = [];
$historialCajas = [];
$efectivoEsperado = 0;

if ($page === 'caja') {
    $stmt = db()->prepare(
        "SELECT *
         FROM cajas
         WHERE id_negocio = :negocio
           AND estado = 'abierta'
         ORDER BY id_caja DESC
         LIMIT 1"
    );

    $stmt->execute(['negocio' => $negocio]);
    $cajaAbierta = $stmt->fetch();

    if ($cajaAbierta) {
        $efectivoEsperado = round(
            (float)$cajaAbierta['saldo_inicial'] +
            (float)$cajaAbierta['total_ingresos'] -
            (float)$cajaAbierta['total_egresos'],
            2
        );

        $stmt = db()->prepare(
            "SELECT m.*, u.nombre AS usuario
             FROM movimientos_caja m
             LEFT JOIN usuarios u
               ON u.id_usuario = m.id_usuario
              AND u.id_negocio = m.id_negocio
             WHERE m.id_negocio = :negocio
               AND m.id_caja = :caja
             ORDER BY m.id_movimiento DESC"
        );

        $stmt->execute([
            'negocio' => $negocio,
            'caja' => (int)$cajaAbierta['id_caja']
        ]);

        $movimientosCaja = $stmt->fetchAll();
    }

    $stmt = db()->prepare(
        "SELECT *
         FROM cajas
         WHERE id_negocio = :negocio
         ORDER BY id_caja DESC
         LIMIT 30"
    );

    $stmt->execute(['negocio' => $negocio]);
    $historialCajas = $stmt->fetchAll();
}

// =====================================================
// 12. CONTADORES DEL NEGOCIO
// =====================================================

$totalProductos = 0;
$totalClientes = 0;
$totalCategorias = count($categorias);
$totalVentasHoy = 0;
$dineroVentasHoy = 0;

if ($user) {
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM productos WHERE id_negocio = :negocio"
    );

    $stmt->execute(['negocio' => $negocio]);
    $totalProductos = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM clientes WHERE id_negocio = :negocio"
    );

    $stmt->execute(['negocio' => $negocio]);
    $totalClientes = (int)$stmt->fetchColumn();

    $stmt = db()->prepare(
        "SELECT COUNT(*) AS cantidad,
                COALESCE(SUM(total), 0) AS dinero
         FROM ventas
         WHERE id_negocio = :negocio
           AND estado = 'pagada'
           AND DATE(fecha) = CURDATE()"
    );

    $stmt->execute(['negocio' => $negocio]);
    $resumen = $stmt->fetch();

    $totalVentasHoy = (int)$resumen['cantidad'];
    $dineroVentasHoy = (float)$resumen['dinero'];
}

// =====================================================
// 13. TÍTULOS Y MENSAJES
// =====================================================

$flash = take_flash();
$tituloPagina = 'Panel principal';

$titulos = [
    'productos' => 'Productos e inventario',
    'categorias' => 'Categorías',
    'clientes' => 'Clientes',
    'ventas' => 'Ventas',
    'caja' => 'Caja'
];

if (isset($titulos[$page])) {
    $tituloPagina = $titulos[$page];
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>CARVEX | <?= e($tituloPagina) ?></title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/app.css" rel="stylesheet">
</head>

<body>

<?php if ($page === 'login'): ?>

<main class="login-wrap">
    <section class="login-card">
        <div class="brand-mark">C</div>

        <div class="text-center mb-4">
            <h1 class="h3 fw-bold mb-1">CARVEX</h1>
            <p class="text-secondary">Gestión comercial inteligente</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-danger">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php?page=login">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

            <label class="form-label" for="email">Correo electrónico</label>
            <input
                class="form-control mb-3"
                id="email"
                name="email"
                type="email"
                required
                autocomplete="username"
            >

            <label class="form-label" for="password">Contraseña</label>
            <input
                class="form-control mb-4"
                id="password"
                name="password"
                type="password"
                required
                autocomplete="current-password"
            >

            <button type="submit" class="btn btn-primary w-100 py-2">
                Ingresar
            </button>
        </form>

        <p class="small text-secondary text-center mt-4 mb-0">
            Acceso privado de tu negocio
        </p>
    </section>
</main>

<?php else: ?>

<div class="app-shell">

    <aside class="sidebar">

        <a class="brand" href="index.php?page=dashboard">
            <span class="brand-mark small-mark">C</span>
            <span>CARVEX</span>
        </a>

        <div class="side-caption">MENÚ PRINCIPAL</div>

        <?php
        $menu = [
            'dashboard' => ['▦', 'Panel principal'],
            'productos' => ['▤', 'Productos e inventario'],
            'categorias' => ['▦', 'Categorías'],
            'clientes' => ['♙', 'Clientes'],
            'ventas' => ['▣', 'Ventas'],
            'caja' => ['▧', 'Caja']
        ];
        ?>

        <?php foreach ($menu as $clave => $item): ?>
            <a
                class="nav-link <?= $page === $clave ? 'active' : '' ?>"
                href="index.php?page=<?= e($clave) ?>"
            >
                <?= $item[0] ?> <span><?= e($item[1]) ?></span>
            </a>
        <?php endforeach; ?>

       <a class="nav-link" href="reportes.php">
    ▥ <span>Reportes</span>
</a>

        <div class="sidebar-bottom">
            <a class="nav-link" href="index.php?page=logout">
                ↪ <span>Cerrar sesión</span>
            </a>
        </div>

    </aside>

    <main class="main-area">

        <header class="topbar">
            <div>
                <span class="text-secondary small">GESTIÓN COMERCIAL</span>
                <div class="fw-semibold"><?= e($tituloPagina) ?></div>
            </div>

            <div class="user-chip">
                <span class="avatar">
                    <?= e(strtoupper(substr($user['nombre'], 0, 1))) ?>
                </span>

                <span>
                    <?= e($user['nombre']) ?>
                    <small><?= e($user['rol']) ?></small>
                </span>
            </div>
        </header>

        <div class="container-fluid content-area">

            <?php if ($flash): ?>
                <div class="alert <?= ($flash['type'] ?? '') === 'error' ? 'alert-danger' : 'alert-success' ?>">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <!-- =========================================
                 MÓDULO CAJA
            ========================================== -->

            <?php if ($page === 'caja'): ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Control de caja</h1>
                    <p class="text-secondary">
                        Administra aperturas, ingresos, egresos y cierres de caja.
                    </p>
                </div>

                <?php if (!$cajaAbierta): ?>

                    <section class="panel mb-4">
                        <div class="alert alert-warning">
                            No hay una caja abierta actualmente.
                        </div>

                        <h2 class="h5 fw-bold mb-3">Abrir caja</h2>

                        <form method="POST" action="index.php?page=caja">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="accion" value="abrir">

                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label" for="saldo_inicial">
                                        Saldo inicial en efectivo
                                    </label>

                                    <input
                                        type="number"
                                        class="form-control"
                                        name="saldo_inicial"
                                        id="saldo_inicial"
                                        min="0"
                                        step="0.01"
                                        value="0"
                                        required
                                    >
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">
                                        Abrir caja
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                <?php else: ?>

                    <section class="panel mb-4">
                        <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
                            <div>
                                <h2 class="h5 fw-bold mb-1">
                                    Caja #<?= (int)$cajaAbierta['id_caja'] ?>
                                </h2>
                                <span class="badge bg-success">Caja abierta</span>
                            </div>

                            <div class="text-secondary small">
                                Apertura: <?= e($cajaAbierta['fecha_apertura']) ?>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="metric-card">
                                    <span>Saldo inicial</span>
                                    <strong><?= carvex_dinero($cajaAbierta['saldo_inicial']) ?></strong>
                                </div>
                            </div>

                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="metric-card">
                                    <span>Ingresos</span>
                                    <strong class="text-success">
                                        <?= carvex_dinero($cajaAbierta['total_ingresos']) ?>
                                    </strong>
                                </div>
                            </div>

                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="metric-card">
                                    <span>Egresos</span>
                                    <strong class="text-danger">
                                        <?= carvex_dinero($cajaAbierta['total_egresos']) ?>
                                    </strong>
                                </div>
                            </div>

                            <div class="col-12 col-md-6 col-xl-3">
                                <div class="metric-card">
                                    <span>Efectivo esperado</span>
                                    <strong class="text-primary">
                                        <?= carvex_dinero($efectivoEsperado) ?>
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="panel mb-4">
                        <h2 class="h5 fw-bold mb-3">Registrar movimiento manual</h2>

                        <form method="POST" action="index.php?page=caja">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="accion" value="movimiento">

                            <div class="row g-3">
                                <div class="col-12 col-md-3">
                                    <label class="form-label">Tipo</label>
                                    <select class="form-select" name="tipo" required>
                                        <option value="ingreso">Ingreso</option>
                                        <option value="egreso">Egreso</option>
                                    </select>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="form-label">Concepto</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        name="concepto"
                                        maxlength="200"
                                        required
                                        placeholder="Ej. Compra de papelería"
                                    >
                                </div>

                                <div class="col-12 col-md-2">
                                    <label class="form-label">Valor</label>
                                    <input
                                        type="number"
                                        class="form-control"
                                        name="valor"
                                        min="0.01"
                                        step="0.01"
                                        required
                                    >
                                </div>

                                <div class="col-12 col-md-3">
                                    <label class="form-label">Observación</label>
                                    <input
                                        type="text"
                                        class="form-control"
                                        name="observacion"
                                        placeholder="Opcional"
                                    >
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-outline-primary">
                                        Registrar movimiento
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                    <section class="panel mb-4">
                        <h2 class="h5 fw-bold mb-3">Cerrar caja</h2>

                        <div class="alert alert-info">
                            Efectivo esperado:
                            <strong><?= carvex_dinero($efectivoEsperado) ?></strong>.
                            Cuenta el dinero físico disponible e ingresa el valor real.
                        </div>

                        <form
                            method="POST"
                            action="index.php?page=caja"
                            onsubmit="return confirm('¿Confirmas el cierre de caja? No podrás registrar más movimientos en esta caja.');"
                        >
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="accion" value="cerrar">

                            <div class="row g-3">
                                <div class="col-12 col-md-5">
                                    <label class="form-label" for="saldo_final">
                                        Efectivo contado
                                    </label>

                                    <input
                                        type="number"
                                        class="form-control"
                                        id="saldo_final"
                                        name="saldo_final"
                                        min="0"
                                        step="0.01"
                                        required
                                    >
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-danger">
                                        Cerrar caja
                                    </button>
                                </div>
                            </div>
                        </form>
                    </section>

                    <section class="panel mb-4">
                        <h2 class="h5 fw-bold mb-3">Movimientos de la caja abierta</h2>

                        <?php if ($movimientosCaja): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Tipo</th>
                                            <th>Concepto</th>
                                            <th>Usuario</th>
                                            <th>Valor</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($movimientosCaja as $mov): ?>
                                            <tr>
                                                <td><?= e($mov['fecha']) ?></td>
                                                <td>
                                                    <?php if ($mov['tipo'] === 'ingreso'): ?>
                                                        <span class="badge bg-success">Ingreso</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger">Egreso</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <?= e($mov['concepto']) ?>
                                                    <?php if (!empty($mov['observacion'])): ?>
                                                        <br>
                                                        <small class="text-secondary">
                                                            <?= e($mov['observacion']) ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= e($mov['usuario'] ?? '') ?></td>
                                                <td><?= carvex_dinero($mov['valor']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <strong>No hay movimientos todavía.</strong>
                                <p class="text-secondary mb-0">
                                    Las ventas en efectivo aparecerán aquí automáticamente.
                                </p>
                            </div>
                        <?php endif; ?>
                    </section>

                <?php endif; ?>

                <section class="panel">
                    <h2 class="h5 fw-bold mb-3">Historial de cajas</h2>

                    <?php if ($historialCajas): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>N.º</th>
                                        <th>Apertura</th>
                                        <th>Cierre</th>
                                        <th>Inicial</th>
                                        <th>Ingresos</th>
                                        <th>Egresos</th>
                                        <th>Final</th>
                                        <th>Diferencia</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($historialCajas as $registro): ?>
                                        <tr>
                                            <td>#<?= (int)$registro['id_caja'] ?></td>
                                            <td><?= e($registro['fecha_apertura']) ?></td>
                                            <td><?= e($registro['fecha_cierre'] ?? 'En curso') ?></td>
                                            <td><?= carvex_dinero($registro['saldo_inicial']) ?></td>
                                            <td><?= carvex_dinero($registro['total_ingresos']) ?></td>
                                            <td><?= carvex_dinero($registro['total_egresos']) ?></td>
                                            <td>
                                                <?= $registro['saldo_final'] !== null
                                                    ? carvex_dinero($registro['saldo_final'])
                                                    : '—' ?>
                                            </td>
                                            <td>
                                                <?= $registro['diferencia'] !== null
                                                    ? carvex_dinero($registro['diferencia'])
                                                    : '—' ?>
                                            </td>
                                            <td>
                                                <?php if ($registro['estado'] === 'abierta'): ?>
                                                    <span class="badge bg-success">Abierta</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Cerrada</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <strong>No hay cajas registradas.</strong>
                        </div>
                    <?php endif; ?>
                </section>

            <!-- =========================================
                 MÓDULO CLIENTES
            ========================================== -->

            <?php elseif ($page === 'clientes'): ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Clientes</h1>
                    <p class="text-secondary">Registra y administra los clientes.</p>
                </div>

                <section class="panel mb-4">
                    <h2 class="h5 fw-bold mb-3">Registrar cliente</h2>

                    <form method="POST" action="index.php?page=clientes">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="accion" value="crear">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Nombre completo *</label>
                                <input class="form-control" name="nombre" maxlength="150" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Documento</label>
                                <input class="form-control" name="documento" maxlength="30">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Teléfono</label>
                                <input class="form-control" name="telefono" maxlength="30">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Correo</label>
                                <input class="form-control" type="email" name="correo" maxlength="150">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Dirección</label>
                                <input class="form-control" name="direccion" maxlength="200">
                            </div>

                            <div class="col-12">
                                <button class="btn btn-primary" type="submit">
                                    Registrar cliente
                                </button>
                            </div>
                        </div>
                    </form>
                </section>

                <section class="panel mb-4">
                    <h2 class="h5 fw-bold mb-3">Buscar clientes</h2>

                    <form method="GET" action="index.php" class="row g-2">
                        <input type="hidden" name="page" value="clientes">

                        <div class="col-md-9">
                            <input
                                class="form-control"
                                type="search"
                                name="buscar"
                                value="<?= e($busquedaClientes) ?>"
                                placeholder="Nombre, documento, teléfono o correo"
                            >
                        </div>

                        <div class="col-md-2">
                            <button class="btn btn-primary w-100">Buscar</button>
                        </div>

                        <div class="col-md-1">
                            <a class="btn btn-outline-secondary w-100" href="index.php?page=clientes">
                                Limpiar
                            </a>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="h5 fw-bold mb-3">
                        Clientes registrados (<?= count($clientes) ?>)
                    </h2>

                    <?php if ($clientes): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Documento</th>
                                        <th>Teléfono</th>
                                        <th>Correo</th>
                                        <th>Dirección</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($clientes as $cliente): ?>
                                        <tr>
                                            <td><?= e($cliente['nombre']) ?></td>
                                            <td><?= e($cliente['documento'] ?? '') ?></td>
                                            <td><?= e($cliente['telefono'] ?? '') ?></td>
                                            <td><?= e($cliente['correo'] ?? '') ?></td>
                                            <td><?= e($cliente['direccion'] ?? '') ?></td>
                                            <td>
                                                <details>
                                                    <summary class="btn btn-sm btn-outline-primary">
                                                        Editar
                                                    </summary>

                                                    <form method="POST" action="index.php?page=clientes" class="mt-2">
                                                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="accion" value="editar">
                                                        <input type="hidden" name="id_cliente" value="<?= (int)$cliente['id_cliente'] ?>">

                                                        <input class="form-control form-control-sm mb-1" name="nombre" value="<?= e($cliente['nombre']) ?>" required>
                                                        <input class="form-control form-control-sm mb-1" name="documento" value="<?= e($cliente['documento'] ?? '') ?>">
                                                        <input class="form-control form-control-sm mb-1" name="telefono" value="<?= e($cliente['telefono'] ?? '') ?>">
                                                        <input class="form-control form-control-sm mb-1" name="correo" type="email" value="<?= e($cliente['correo'] ?? '') ?>">
                                                        <input class="form-control form-control-sm mb-1" name="direccion" value="<?= e($cliente['direccion'] ?? '') ?>">

                                                        <button class="btn btn-sm btn-primary w-100">
                                                            Guardar
                                                        </button>
                                                    </form>
                                                </details>

                                                <form method="POST" action="index.php?page=clientes" class="mt-2" onsubmit="return confirm('¿Eliminar cliente?');">
                                                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="accion" value="eliminar">
                                                    <input type="hidden" name="id_cliente" value="<?= (int)$cliente['id_cliente'] ?>">

                                                    <button class="btn btn-sm btn-outline-danger w-100">
                                                        Eliminar
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <strong>No hay clientes registrados.</strong>
                        </div>
                    <?php endif; ?>
                </section>

            <!-- =========================================
                 MÓDULO CATEGORÍAS
            ========================================== -->

            <?php elseif ($page === 'categorias'): ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Categorías</h1>
                    <p class="text-secondary">Organiza los productos del negocio.</p>
                </div>

                <section class="panel mb-4">
                    <h2 class="h5 fw-bold mb-3">Registrar categoría</h2>

                    <form method="POST" action="index.php?page=categorias" class="row g-3">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="accion" value="crear">

                        <div class="col-md-8">
                            <label class="form-label">Nombre</label>
                            <input class="form-control" name="nombre" maxlength="100" required>
                        </div>

                        <div class="col-md-4 d-flex align-items-end">
                            <button class="btn btn-primary w-100">Registrar categoría</button>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="h5 fw-bold mb-3">Categorías registradas</h2>

                    <?php if ($categorias): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Nombre</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($categorias as $categoria): ?>
                                        <tr>
                                            <td><?= e($categoria['nombre']) ?></td>
                                            <td>
                                                <form method="POST" action="index.php?page=categorias" class="d-flex gap-2">
                                                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="id_categoria" value="<?= (int)$categoria['id_categoria'] ?>">

                                                    <input class="form-control form-control-sm" name="nombre" value="<?= e($categoria['nombre']) ?>" required>

                                                    <button class="btn btn-sm btn-outline-primary" name="accion" value="editar">
                                                        Editar
                                                    </button>

                                                    <button
                                                        class="btn btn-sm btn-outline-danger"
                                                        name="accion"
                                                        value="eliminar"
                                                        onclick="return confirm('¿Eliminar categoría?');"
                                                    >
                                                        Eliminar
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <strong>No hay categorías registradas.</strong>
                        </div>
                    <?php endif; ?>
                </section>

            <!-- =========================================
                 MÓDULO PRODUCTOS
            ========================================== -->

            <?php elseif ($page === 'productos'): ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Productos e inventario</h1>
                    <p class="text-secondary">Administra el catálogo de productos.</p>
                </div>

                <section class="panel mb-4">
                    <h2 class="h5 fw-bold mb-3">Registrar producto</h2>

                    <form method="POST" action="index.php?page=productos">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Nombre *</label>
                                <input class="form-control" name="nombre" maxlength="150" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Código</label>
                                <input class="form-control" name="codigo" maxlength="60">
                            </div>

                            <div class="col-12">
                                <label class="form-label">Descripción</label>
                                <textarea class="form-control" name="descripcion" rows="2"></textarea>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Categoría</label>
                                <select class="form-select" name="id_categoria">
                                    <option value="">Sin categoría</option>
                                    <?php foreach ($categorias as $categoria): ?>
                                        <option value="<?= (int)$categoria['id_categoria'] ?>">
                                            <?= e($categoria['nombre']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Precio compra</label>
                                <input class="form-control" type="number" name="precio_compra" min="0" step="0.01" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Precio venta</label>
                                <input class="form-control" type="number" name="precio_venta" min="0" step="0.01" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Existencias</label>
                                <input class="form-control" type="number" name="stock" min="0" step="1" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Stock mínimo</label>
                                <input class="form-control" type="number" name="stock_minimo" min="0" step="1" value="0" required>
                            </div>

                            <div class="col-12">
                                <button class="btn btn-primary">Registrar producto</button>
                            </div>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <h2 class="h5 fw-bold mb-3">
                        Productos registrados (<?= count($productos) ?>)
                    </h2>

                    <?php if ($productos): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Código</th>
                                        <th>Producto</th>
                                        <th>Categoría</th>
                                        <th>Compra</th>
                                        <th>Venta</th>
                                        <th>Stock</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($productos as $producto): ?>
                                        <tr>
                                            <td><?= e($producto['codigo'] ?? '') ?></td>
                                            <td>
                                                <strong><?= e($producto['nombre']) ?></strong>
                                                <?php if (!empty($producto['descripcion'])): ?>
                                                    <br>
                                                    <small class="text-secondary">
                                                        <?= e($producto['descripcion']) ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($producto['categoria'] ?? 'Sin categoría') ?></td>
                                            <td><?= carvex_dinero($producto['precio_compra']) ?></td>
                                            <td><?= carvex_dinero($producto['precio_venta']) ?></td>
                                            <td>
                                                <?php if ((int)$producto['stock'] <= (int)$producto['stock_minimo']): ?>
                                                    <span class="badge bg-danger">
                                                        <?= (int)$producto['stock'] ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">
                                                        <?= (int)$producto['stock'] ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?= $producto['estado'] === 'activo'
                                                    ? '<span class="badge bg-success">Activo</span>'
                                                    : '<span class="badge bg-secondary">Inactivo</span>' ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <strong>No hay productos registrados.</strong>
                        </div>
                    <?php endif; ?>
                </section>

            <!-- =========================================
                 MÓDULO VENTAS
            ========================================== -->

            <?php elseif ($page === 'ventas'): ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Ventas</h1>
                    <p class="text-secondary">
                        Registra ventas y controla el inventario y la caja.
                    </p>
                </div>

                <section class="panel mb-4">
                    <h2 class="h5 fw-bold mb-3">Registrar nueva venta</h2>

                    <?php if (!$productosVenta): ?>
                        <div class="alert alert-warning">
                            No hay productos activos con existencias disponibles.
                        </div>
                    <?php else: ?>

                        <form method="POST" action="index.php?page=ventas" id="formVenta">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="accion" value="crear">

                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label">Cliente</label>
                                    <select class="form-select" name="id_cliente">
                                        <option value="">Cliente general</option>
                                        <?php foreach ($clientesVenta as $cliente): ?>
                                            <option value="<?= (int)$cliente['id_cliente'] ?>">
                                                <?= e($cliente['nombre']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Método de pago *</label>
                                    <select class="form-select" name="metodo_pago" required>
                                        <option value="">Selecciona</option>
                                        <option value="efectivo">Efectivo</option>
                                        <option value="transferencia">Transferencia</option>
                                        <option value="tarjeta">Tarjeta</option>
                                        <option value="otro">Otro</option>
                                    </select>
                                </div>
                            </div>

                            <h3 class="h6 fw-bold">Productos de la venta</h3>

                            <div id="contenedorProductos">
                                <div class="row g-2 align-items-end producto-fila mb-3">
                                    <div class="col-md-7">
                                        <label class="form-label">Producto</label>
                                        <select class="form-select producto-select" name="productos[]" required>
                                            <option value="">Selecciona</option>
                                            <?php foreach ($productosVenta as $producto): ?>
                                                <option
                                                    value="<?= (int)$producto['id_producto'] ?>"
                                                    data-precio="<?= e($producto['precio_venta']) ?>"
                                                    data-stock="<?= (int)$producto['stock'] ?>"
                                                >
                                                    <?= e($producto['nombre']) ?>
                                                    | Stock: <?= (int)$producto['stock'] ?>
                                                    | <?= carvex_dinero($producto['precio_venta']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="col-8 col-md-3">
                                        <label class="form-label">Cantidad</label>
                                        <input
                                            type="number"
                                            class="form-control cantidad-input"
                                            name="cantidades[]"
                                            min="1"
                                            value="1"
                                            required
                                        >
                                    </div>

                                    <div class="col-4 col-md-2">
                                        <button type="button" class="btn btn-outline-danger w-100 quitar-producto" disabled>
                                            Quitar
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button type="button" class="btn btn-outline-primary btn-sm mb-4" id="agregarProducto">
                                + Agregar producto
                            </button>

                            <div class="row justify-content-end">
                                <div class="col-md-5">
                                    <label class="form-label">Descuento en pesos</label>
                                    <input
                                        type="number"
                                        class="form-control"
                                        id="descuento"
                                        name="descuento"
                                        min="0"
                                        step="0.01"
                                        value="0"
                                        required
                                    >

                                    <div class="d-flex justify-content-between mt-3">
                                        <span>Subtotal</span>
                                        <strong id="subtotalEstimado">$0,00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between">
                                        <span>Descuento</span>
                                        <strong id="descuentoEstimado">$0,00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between border-top pt-3 mt-2">
                                        <strong>TOTAL</strong>
                                        <strong class="fs-4 text-primary" id="totalEstimado">$0,00</strong>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4">
                                <button
                                    type="submit"
                                    class="btn btn-primary btn-lg"
                                    onclick="return confirm('¿Confirmas el registro de esta venta?');"
                                >
                                    Confirmar y registrar venta
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>

                <?php if ($ventaConsultada): ?>
                    <section class="panel mb-4">
                        <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
                            <h2 class="h5 fw-bold">
                                Venta #<?= (int)$ventaConsultada['id_venta'] ?>
                            </h2>

                            <span class="badge <?= $ventaConsultada['estado'] === 'pagada' ? 'bg-success' : 'bg-danger' ?>">
                                <?= e(ucfirst($ventaConsultada['estado'])) ?>
                            </span>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-4">
                                <small class="text-secondary">Fecha</small>
                                <div><?= e($ventaConsultada['fecha']) ?></div>
                            </div>

                            <div class="col-md-4">
                                <small class="text-secondary">Cliente</small>
                                <div><?= e($ventaConsultada['cliente'] ?? 'Cliente general') ?></div>
                            </div>

                            <div class="col-md-4">
                                <small class="text-secondary">Vendedor</small>
                                <div><?= e($ventaConsultada['vendedor'] ?? '') ?></div>
                            </div>

                            <div class="col-md-4">
                                <small class="text-secondary">Método de pago</small>
                                <div><?= e(ucfirst($ventaConsultada['metodo_pago'] ?? '')) ?></div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Cantidad</th>
                                        <th>Precio</th>
                                        <th>Subtotal</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($detalleVenta as $item): ?>
                                        <tr>
                                            <td><?= e($item['producto']) ?></td>
                                            <td><?= (int)$item['cantidad'] ?></td>
                                            <td><?= carvex_dinero($item['precio_unitario']) ?></td>
                                            <td><?= carvex_dinero($item['subtotal']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="row justify-content-end">
                            <div class="col-md-4">
                                <div class="d-flex justify-content-between">
                                    <span>Subtotal</span>
                                    <strong><?= carvex_dinero($ventaConsultada['subtotal']) ?></strong>
                                </div>

                                <div class="d-flex justify-content-between">
                                    <span>Descuento</span>
                                    <strong><?= carvex_dinero($ventaConsultada['descuento']) ?></strong>
                                </div>

                                <div class="d-flex justify-content-between border-top pt-3 mt-2">
                                    <strong>Total</strong>
                                    <strong class="fs-4 text-primary">
                                        <?= carvex_dinero($ventaConsultada['total']) ?>
                                    </strong>
                                </div>
                            </div>
                        </div>

                        <?php if ($ventaConsultada['estado'] === 'pagada'): ?>
                            <form
                                method="POST"
                                action="index.php?page=ventas"
                                class="mt-4"
                                onsubmit="return confirm('¿Confirmas anular esta venta?');"
                            >
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="accion" value="anular">
                                <input type="hidden" name="id_venta" value="<?= (int)$ventaConsultada['id_venta'] ?>">

                                <button class="btn btn-outline-danger">
                                    Anular venta y devolver inventario
                                </button>
                            </form>
                        <?php endif; ?>
                    </section>
                <?php elseif (isset($_GET['ver'])): ?>
                    <div class="alert alert-warning">No se encontró la venta.</div>
                <?php endif; ?>

                <section class="panel">
                    <h2 class="h5 fw-bold mb-3">Historial de ventas</h2>

                    <?php if ($ventas): ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>N.º</th>
                                        <th>Fecha</th>
                                        <th>Cliente</th>
                                        <th>Pago</th>
                                        <th>Total</th>
                                        <th>Estado</th>
                                        <th>Detalle</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($ventas as $venta): ?>
                                        <tr>
                                            <td>#<?= (int)$venta['id_venta'] ?></td>
                                            <td><?= e($venta['fecha']) ?></td>
                                            <td><?= e($venta['cliente'] ?? 'Cliente general') ?></td>
                                            <td><?= e(ucfirst($venta['metodo_pago'] ?? '')) ?></td>
                                            <td><?= carvex_dinero($venta['total']) ?></td>
                                            <td>
                                                <?php if ($venta['estado'] === 'pagada'): ?>
                                                    <span class="badge bg-success">Pagada</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Anulada</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a
                                                    class="btn btn-sm btn-outline-primary"
                                                    href="index.php?page=ventas&ver=<?= (int)$venta['id_venta'] ?>"
                                                >
                                                    Ver
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-secondary mb-0">
                            Se muestran las últimas 100 ventas.
                        </p>
                    <?php else: ?>
                        <div class="empty-state">
                            <strong>Todavía no hay ventas registradas.</strong>
                        </div>
                    <?php endif; ?>
                </section>

            <!-- =========================================
                 PANEL PRINCIPAL
            ========================================== -->

            <?php else: ?>

                <div class="mb-4">
                    <h1 class="h3 fw-bold">Hola, <?= e($user['nombre']) ?></h1>
                    <p class="text-secondary mb-0">Este es el resumen de tu negocio.</p>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="metric-card">
                            <span>Ventas de hoy</span>
                            <strong><?= carvex_dinero($dineroVentasHoy) ?></strong>
                            <small><?= $totalVentasHoy ?> ventas pagadas</small>
                        </div>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="metric-card">
                            <span>Productos</span>
                            <strong><?= $totalProductos ?></strong>
                            <small>Catálogo</small>
                        </div>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="metric-card">
                            <span>Categorías</span>
                            <strong><?= $totalCategorias ?></strong>
                            <small>Registradas</small>
                        </div>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <div class="metric-card">
                            <span>Clientes</span>
                            <strong><?= $totalClientes ?></strong>
                            <small>Registrados</small>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-8">
                        <section class="panel h-100">
                            <h2 class="h5 fw-bold">Actividad del negocio</h2>

                            <div class="empty-state">
                                <div class="empty-icon">▥</div>
                                <strong>Tu actividad aparecerá aquí</strong>
                                <p class="text-secondary mb-0">
                                    Aquí podrás consultar información de tu negocio.
                                </p>
                            </div>
                        </section>
                    </div>

                    <div class="col-12 col-lg-4">
                        <section class="panel h-100">
                            <h2 class="h5 fw-bold">Próximos pasos</h2>

                            <ul class="check-list">
                                <li>Configurar datos del negocio</li>
                                <li>Crear categorías y productos</li>
                                <li>Registrar clientes</li>
                                <li>Registrar inventario inicial</li>
                                <li>Abrir caja y registrar movimientos</li>
                            </ul>
                        </section>
                    </div>
                </div>

                <p class="text-secondary small mt-4">
                    CARVEX · Versión inicial de desarrollo
                </p>

            <?php endif; ?>

        </div>
    </main>
</div>

<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php if ($page === 'ventas'): ?>
<script>
(function () {
    var contenedor = document.getElementById('contenedorProductos');
    var botonAgregar = document.getElementById('agregarProducto');
    var descuentoInput = document.getElementById('descuento');

    if (!contenedor || !botonAgregar || !descuentoInput) {
        return;
    }

    function dinero(valor) {
        return '$' + Number(valor).toLocaleString('es-CO', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function calcular() {
        var subtotal = 0;
        var filas = contenedor.querySelectorAll('.producto-fila');

        filas.forEach(function (fila) {
            var select = fila.querySelector('.producto-select');
            var cantidad = fila.querySelector('.cantidad-input');
            var opcion = select.options[select.selectedIndex];

            var precio = opcion && opcion.dataset.precio
                ? Number(opcion.dataset.precio)
                : 0;

            var unidades = Number(cantidad.value || 0);

            if (unidades > 0) {
                subtotal += precio * unidades;
            }
        });

        var descuento = Math.max(0, Number(descuentoInput.value || 0));
        var total = Math.max(0, subtotal - descuento);

        document.getElementById('subtotalEstimado').textContent = dinero(subtotal);
        document.getElementById('descuentoEstimado').textContent = dinero(descuento);
        document.getElementById('totalEstimado').textContent = dinero(total);
    }

    function actualizarBotones() {
        var filas = contenedor.querySelectorAll('.producto-fila');

        filas.forEach(function (fila) {
            fila.querySelector('.quitar-producto').disabled = filas.length === 1;
        });
    }

    botonAgregar.addEventListener('click', function () {
        var primera = contenedor.querySelector('.producto-fila');
        var nueva = primera.cloneNode(true);

        nueva.querySelector('.producto-select').selectedIndex = 0;
        nueva.querySelector('.cantidad-input').value = 1;

        contenedor.appendChild(nueva);

        actualizarBotones();
        calcular();
    });

    contenedor.addEventListener('change', calcular);
    contenedor.addEventListener('input', calcular);
    descuentoInput.addEventListener('input', calcular);

    contenedor.addEventListener('click', function (evento) {
        if (evento.target.classList.contains('quitar-producto')) {
            var filas = contenedor.querySelectorAll('.producto-fila');

            if (filas.length > 1) {
                evento.target.closest('.producto-fila').remove();
                actualizarBotones();
                calcular();
            }
        }
    });

    var formulario = document.getElementById('formVenta');

    formulario.addEventListener('submit', function (evento) {
        var filas = contenedor.querySelectorAll('.producto-fila');
        var valido = true;

        filas.forEach(function (fila) {
            var select = fila.querySelector('.producto-select');
            var cantidad = fila.querySelector('.cantidad-input');
            var opcion = select.options[select.selectedIndex];

            var stock = opcion && opcion.dataset.stock
                ? Number(opcion.dataset.stock)
                : 0;

            if (!select.value || Number(cantidad.value) < 1) {
                valido = false;
            }

            if (Number(cantidad.value) > stock) {
                valido = false;
                alert('La cantidad supera el stock disponible.');
            }
        });

        if (!valido) {
            evento.preventDefault();
        }
    });

    actualizarBotones();
    calcular();
})();
</script>
<?php endif; ?>

</body>
</html>
