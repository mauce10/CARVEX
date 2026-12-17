
<?php
require_once dirname(__DIR__) . '/app/bootstrap.php';

// =====================================================
// CARVEX - MÓDULO DE REPORTES
// =====================================================

$user = current_user();

if (!$user) {
    header('Location: index.php?page=login');
    exit;
}

$negocio = (int)$user['id_negocio'];
$pdo = db();

function reporte_e($valor)
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function reporte_dinero($valor)
{
    return '$' . number_format((float)$valor, 2, ',', '.');
}

// =====================================================
// VALIDAR FECHAS
// =====================================================

$hoy = date('Y-m-d');
$primerDiaMes = date('Y-m-01');

$desde = isset($_GET['desde']) ? trim($_GET['desde']) : $primerDiaMes;
$hasta = isset($_GET['hasta']) ? trim($_GET['hasta']) : $hoy;

function reporte_fecha_valida($fecha)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes)) {
        return false;
    }

    return checkdate(
        (int)$partes[2],
        (int)$partes[3],
        (int)$partes[1]
    );
}

$errorFecha = '';

if (!reporte_fecha_valida($desde) || !reporte_fecha_valida($hasta)) {
    $errorFecha = 'Selecciona fechas válidas.';
    $desde = $primerDiaMes;
    $hasta = $hoy;
}

if ($desde > $hasta) {
    $errorFecha = 'La fecha inicial no puede ser posterior a la fecha final.';
    $desde = $primerDiaMes;
    $hasta = $hoy;
}

$inicio = $desde . ' 00:00:00';
$fin = $hasta . ' 23:59:59';

// =====================================================
// CONSULTAS DE REPORTES
// =====================================================

$resumen = [
    'cantidad' => 0,
    'ingresos' => 0,
    'subtotal' => 0,
    'descuentos' => 0,
    'promedio' => 0
];

$sql = "SELECT
            COUNT(*) AS cantidad,
            COALESCE(SUM(total), 0) AS ingresos,
            COALESCE(SUM(subtotal), 0) AS subtotal,
            COALESCE(SUM(descuento), 0) AS descuentos
        FROM ventas
        WHERE id_negocio = :negocio
          AND estado = 'pagada'
          AND fecha BETWEEN :inicio AND :fin";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$resumen = $stmt->fetch();

$resumen['cantidad'] = (int)$resumen['cantidad'];
$resumen['ingresos'] = (float)$resumen['ingresos'];
$resumen['subtotal'] = (float)$resumen['subtotal'];
$resumen['descuentos'] = (float)$resumen['descuentos'];

$resumen['promedio'] = $resumen['cantidad'] > 0
    ? $resumen['ingresos'] / $resumen['cantidad']
    : 0;

// =====================================================
// VENTAS POR MÉTODO DE PAGO
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(NULLIF(metodo_pago, ''), 'Sin especificar') AS metodo,
        COUNT(*) AS cantidad,
        COALESCE(SUM(total), 0) AS total
     FROM ventas
     WHERE id_negocio = :negocio
       AND estado = 'pagada'
       AND fecha BETWEEN :inicio AND :fin
     GROUP BY metodo_pago
     ORDER BY total DESC"
);

$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$pagos = $stmt->fetchAll();

// =====================================================
// PRODUCTOS MÁS VENDIDOS
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        p.nombre,
        SUM(d.cantidad) AS unidades,
        SUM(d.subtotal) AS ingresos
     FROM detalle_ventas d
     INNER JOIN ventas v
        ON v.id_venta = d.id_venta
       AND v.id_negocio = d.id_negocio
     INNER JOIN productos p
        ON p.id_producto = d.id_producto
       AND p.id_negocio = d.id_negocio
     WHERE d.id_negocio = :negocio
       AND v.estado = 'pagada'
       AND v.fecha BETWEEN :inicio AND :fin
     GROUP BY p.id_producto, p.nombre
     ORDER BY unidades DESC
     LIMIT 10"
);

$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$productosMasVendidos = $stmt->fetchAll();

// =====================================================
// CLIENTES CON MÁS COMPRAS
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(c.nombre, 'Cliente general') AS cliente,
        COUNT(v.id_venta) AS compras,
        SUM(v.total) AS total
     FROM ventas v
     LEFT JOIN clientes c
        ON c.id_cliente = v.id_cliente
       AND c.id_negocio = v.id_negocio
     WHERE v.id_negocio = :negocio
       AND v.estado = 'pagada'
       AND v.fecha BETWEEN :inicio AND :fin
     GROUP BY v.id_cliente, c.nombre
     ORDER BY total DESC
     LIMIT 10"
);

$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$mejoresClientes = $stmt->fetchAll();

// =====================================================
// INVENTARIO BAJO Y AGOTADO
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        nombre,
        codigo,
        stock,
        stock_minimo,
        precio_compra,
        precio_venta
     FROM productos
     WHERE id_negocio = :negocio
       AND estado = 'activo'
       AND stock <= stock_minimo
     ORDER BY stock ASC, nombre ASC"
);

$stmt->execute(['negocio' => $negocio]);
$inventarioBajo = $stmt->fetchAll();

// =====================================================
// UTILIDAD BRUTA ESTIMADA
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(d.subtotal), 0) AS ingresos_productos,
        COALESCE(SUM(d.cantidad * p.precio_compra), 0) AS costo_estimado
     FROM detalle_ventas d
     INNER JOIN ventas v
        ON v.id_venta = d.id_venta
       AND v.id_negocio = d.id_negocio
     INNER JOIN productos p
        ON p.id_producto = d.id_producto
       AND p.id_negocio = d.id_negocio
     WHERE d.id_negocio = :negocio
       AND v.estado = 'pagada'
       AND v.fecha BETWEEN :inicio AND :fin"
);

$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$utilidad = $stmt->fetch();

$ingresosProductos = (float)$utilidad['ingresos_productos'];
$costoEstimado = (float)$utilidad['costo_estimado'];
$utilidadBruta = $ingresosProductos - $costoEstimado;

// =====================================================
// DETALLE DE VENTAS
// =====================================================

$stmt = $pdo->prepare(
    "SELECT
        v.id_venta,
        v.fecha,
        COALESCE(c.nombre, 'Cliente general') AS cliente,
        v.metodo_pago,
        v.subtotal,
        v.descuento,
        v.total
     FROM ventas v
     LEFT JOIN clientes c
        ON c.id_cliente = v.id_cliente
       AND c.id_negocio = v.id_negocio
     WHERE v.id_negocio = :negocio
       AND v.estado = 'pagada'
       AND v.fecha BETWEEN :inicio AND :fin
     ORDER BY v.fecha DESC"
);

$stmt->execute([
    'negocio' => $negocio,
    'inicio' => $inicio,
    'fin' => $fin
]);

$detalleVentas = $stmt->fetchAll();

// =====================================================
// EXPORTAR VENTAS A CSV
// =====================================================

if (isset($_GET['exportar']) && $_GET['exportar'] === 'ventas') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="carvex_ventas_' . $desde . '_' . $hasta . '.csv"');

    $salida = fopen('php://output', 'w');

    // BOM para facilitar la lectura de caracteres en Excel.
    fwrite($salida, "\xEF\xBB\xBF");

    fputcsv($salida, [
        'Numero de venta',
        'Fecha',
        'Cliente',
        'Metodo de pago',
        'Subtotal',
        'Descuento',
        'Total'
    ], ';');

    foreach ($detalleVentas as $venta) {
        fputcsv($salida, [
            $venta['id_venta'],
            $venta['fecha'],
            $venta['cliente'],
            $venta['metodo_pago'],
            $venta['subtotal'],
            $venta['descuento'],
            $venta['total']
        ], ';');
    }

    fclose($salida);
    exit;
}

// =====================================================
// DATOS PARA GRÁFICOS
// =====================================================

$etiquetasPagos = [];
$valoresPagos = [];

foreach ($pagos as $pago) {
    $etiquetasPagos[] = $pago['metodo'];
    $valoresPagos[] = (float)$pago['total'];
}

$etiquetasProductos = [];
$valoresProductos = [];

foreach ($productosMasVendidos as $producto) {
    $etiquetasProductos[] = $producto['nombre'];
    $valoresProductos[] = (int)$producto['unidades'];
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>CARVEX | Reportes</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link href="assets/css/app.css" rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .report-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            height: 100%;
        }

        .report-card span {
            display: block;
            color: #6c757d;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .report-card strong {
            font-size: 24px;
            font-weight: 700;
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        @media print {
            .sidebar,
            .topbar,
            .no-print,
            .btn {
                display: none !important;
            }

            .main-area {
                margin: 0 !important;
                width: 100% !important;
            }

            .content-area {
                padding: 0 !important;
            }

            .panel,
            .report-card {
                break-inside: avoid;
                box-shadow: none !important;
            }

            body {
                background: #fff !important;
            }
        }
    </style>
</head>

<body>

<div class="app-shell">

    <aside class="sidebar">
        <a class="brand" href="index.php?page=dashboard">
            <span class="brand-mark small-mark">C</span>
            <span>CARVEX</span>
        </a>

        <div class="side-caption">MENÚ PRINCIPAL</div>

        <a class="nav-link" href="index.php?page=dashboard">
            ▦ <span>Panel principal</span>
        </a>

        <a class="nav-link" href="index.php?page=productos">
            ▤ <span>Productos e inventario</span>
        </a>

        <a class="nav-link" href="index.php?page=categorias">
            ▦ <span>Categorías</span>
        </a>

        <a class="nav-link" href="index.php?page=clientes">
            ♙ <span>Clientes</span>
        </a>

        <a class="nav-link" href="index.php?page=ventas">
            ▣ <span>Ventas</span>
        </a>

        <a class="nav-link" href="index.php?page=caja">
            ▧ <span>Caja</span>
        </a>

        <a class="nav-link active" href="reportes.php">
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
                <div class="fw-semibold">Reportes del negocio</div>
            </div>

            <div class="user-chip">
                <span class="avatar">
                    <?= reporte_e(strtoupper(substr($user['nombre'], 0, 1))) ?>
                </span>

                <span>
                    <?= reporte_e($user['nombre']) ?>
                    <small><?= reporte_e($user['rol']) ?></small>
                </span>
            </div>
        </header>

        <div class="container-fluid content-area">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
                <div>
                    <h1 class="h3 fw-bold">Reportes</h1>
                    <p class="text-secondary mb-0">
                        Consulta el rendimiento comercial de tu negocio.
                    </p>
                </div>

                <div class="no-print d-flex gap-2">
                    <button class="btn btn-outline-secondary" onclick="window.print()">
                        Imprimir
                    </button>

                    <a
                        class="btn btn-success"
                        href="reportes.php?desde=<?= reporte_e($desde) ?>&hasta=<?= reporte_e($hasta) ?>&exportar=ventas"
                    >
                        Exportar CSV
                    </a>
                </div>
            </div>

            <?php if ($errorFecha !== ''): ?>
                <div class="alert alert-danger">
                    <?= reporte_e($errorFecha) ?>
                </div>
            <?php endif; ?>

            <section class="panel mb-4 no-print">
                <h2 class="h5 fw-bold mb-3">Filtrar reportes por fecha</h2>

                <form method="GET" action="reportes.php" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="desde">Fecha inicial</label>
                        <input
                            type="date"
                            class="form-control"
                            id="desde"
                            name="desde"
                            value="<?= reporte_e($desde) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="hasta">Fecha final</label>
                        <input
                            type="date"
                            class="form-control"
                            id="hasta"
                            name="hasta"
                            value="<?= reporte_e($hasta) ?>"
                            required
                        >
                    </div>

                    <div class="col-md-4 d-flex align-items-end">
                        <button class="btn btn-primary w-100" type="submit">
                            Consultar reportes
                        </button>
                    </div>
                </form>
            </section>

            <!-- INDICADORES -->

            <div class="row g-3 mb-4">

                <div class="col-12 col-md-6 col-xl-3">
                    <div class="report-card">
                        <span>Ingresos por ventas</span>
                        <strong class="text-success">
                            <?= reporte_dinero($resumen['ingresos']) ?>
                        </strong>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <div class="report-card">
                        <span>Ventas pagadas</span>
                        <strong><?= $resumen['cantidad'] ?></strong>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <div class="report-card">
                        <span>Promedio por venta</span>
                        <strong><?= reporte_dinero($resumen['promedio']) ?></strong>
                    </div>
                </div>

                <div class="col-12 col-md-6 col-xl-3">
                    <div class="report-card">
                        <span>Utilidad bruta estimada</span>
                        <strong class="<?= $utilidadBruta >= 0 ? 'text-primary' : 'text-danger' ?>">
                            <?= reporte_dinero($utilidadBruta) ?>
                        </strong>
                    </div>
                </div>

            </div>

            <!-- GRÁFICOS -->

            <div class="row g-3 mb-4">

                <div class="col-12 col-lg-6">
                    <section class="panel h-100">
                        <h2 class="h5 fw-bold mb-3">Ventas por método de pago</h2>

                        <?php if ($pagos): ?>
                            <div class="chart-container">
                                <canvas id="graficoPagos"></canvas>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                No hay ventas en este período.
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <div class="col-12 col-lg-6">
                    <section class="panel h-100">
                        <h2 class="h5 fw-bold mb-3">Productos más vendidos</h2>

                        <?php if ($productosMasVendidos): ?>
                            <div class="chart-container">
                                <canvas id="graficoProductos"></canvas>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                No hay productos vendidos en este período.
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

            </div>

            <!-- MÉTODOS DE PAGO -->

            <section class="panel mb-4">
                <h2 class="h5 fw-bold mb-3">Resumen por método de pago</h2>

                <?php if ($pagos): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Método</th>
                                    <th>Cantidad de ventas</th>
                                    <th>Ingresos</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($pagos as $pago): ?>
                                    <tr>
                                        <td><?= reporte_e(ucfirst($pago['metodo'])) ?></td>
                                        <td><?= (int)$pago['cantidad'] ?></td>
                                        <td><?= reporte_dinero($pago['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">No hay datos disponibles.</div>
                <?php endif; ?>
            </section>

            <!-- PRODUCTOS MÁS VENDIDOS -->

            <section class="panel mb-4">
                <h2 class="h5 fw-bold mb-3">Productos más vendidos</h2>

                <?php if ($productosMasVendidos): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Unidades vendidas</th>
                                    <th>Ingresos generados</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($productosMasVendidos as $producto): ?>
                                    <tr>
                                        <td><?= reporte_e($producto['nombre']) ?></td>
                                        <td><?= (int)$producto['unidades'] ?></td>
                                        <td><?= reporte_dinero($producto['ingresos']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">No hay productos vendidos en el período.</div>
                <?php endif; ?>
            </section>

            <!-- CLIENTES -->

            <section class="panel mb-4">
                <h2 class="h5 fw-bold mb-3">Clientes con mayores compras</h2>

                <?php if ($mejoresClientes): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Número de compras</th>
                                    <th>Total comprado</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($mejoresClientes as $cliente): ?>
                                    <tr>
                                        <td><?= reporte_e($cliente['cliente']) ?></td>
                                        <td><?= (int)$cliente['compras'] ?></td>
                                        <td><?= reporte_dinero($cliente['total']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">No hay compras registradas en este período.</div>
                <?php endif; ?>
            </section>

            <!-- INVENTARIO -->

            <section class="panel mb-4">
                <h2 class="h5 fw-bold mb-3">Inventario bajo o agotado</h2>

                <?php if ($inventarioBajo): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Producto</th>
                                    <th>Existencias</th>
                                    <th>Stock mínimo</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($inventarioBajo as $producto): ?>
                                    <tr>
                                        <td><?= reporte_e($producto['codigo'] ?? '') ?></td>
                                        <td><?= reporte_e($producto['nombre']) ?></td>
                                        <td><?= (int)$producto['stock'] ?></td>
                                        <td><?= (int)$producto['stock_minimo'] ?></td>
                                        <td>
                                            <?php if ((int)$producto['stock'] === 0): ?>
                                                <span class="badge bg-danger">Agotado</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Stock bajo</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success mb-0">
                        No hay productos por debajo del stock mínimo.
                    </div>
                <?php endif; ?>
            </section>

            <!-- UTILIDAD -->

            <section class="panel mb-4">
                <h2 class="h5 fw-bold mb-3">Análisis de utilidad bruta estimada</h2>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="report-card">
                            <span>Ingresos de productos</span>
                            <strong><?= reporte_dinero($ingresosProductos) ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="report-card">
                            <span>Costo estimado de productos</span>
                            <strong><?= reporte_dinero($costoEstimado) ?></strong>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="report-card">
                            <span>Utilidad bruta estimada</span>
                            <strong><?= reporte_dinero($utilidadBruta) ?></strong>
                        </div>
                    </div>
                </div>

                <p class="small text-secondary mt-3 mb-0">
                    Esta utilidad es una estimación calculada con el precio de compra
                    actual de los productos. No representa necesariamente el costo
                    histórico de cada unidad vendida ni incluye otros gastos del negocio.
                </p>
            </section>

            <!-- HISTORIAL DE VENTAS -->

            <section class="panel">
                <h2 class="h5 fw-bold mb-3">Detalle de ventas del período</h2>

                <?php if ($detalleVentas): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>N.º</th>
                                    <th>Fecha</th>
                                    <th>Cliente</th>
                                    <th>Pago</th>
                                    <th>Subtotal</th>
                                    <th>Descuento</th>
                                    <th>Total</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($detalleVentas as $venta): ?>
                                    <tr>
                                        <td>#<?= (int)$venta['id_venta'] ?></td>
                                        <td><?= reporte_e($venta['fecha']) ?></td>
                                        <td><?= reporte_e($venta['cliente']) ?></td>
                                        <td><?= reporte_e(ucfirst($venta['metodo_pago'] ?? '')) ?></td>
                                        <td><?= reporte_dinero($venta['subtotal']) ?></td>
                                        <td><?= reporte_dinero($venta['descuento']) ?></td>
                                        <td><strong><?= reporte_dinero($venta['total']) ?></strong></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        No hay ventas pagadas en el período seleccionado.
                    </div>
                <?php endif; ?>
            </section>

            <p class="text-secondary small mt-4">
                CARVEX · Reportes comerciales
            </p>

        </div>
    </main>

</div>

<script>
(function () {
    var etiquetasPagos = <?= json_encode($etiquetasPagos) ?>;
    var valoresPagos = <?= json_encode($valoresPagos) ?>;

    var etiquetasProductos = <?= json_encode($etiquetasProductos) ?>;
    var valoresProductos = <?= json_encode($valoresProductos) ?>;

    var elementoPagos = document.getElementById('graficoPagos');

    if (elementoPagos) {
        new Chart(elementoPagos, {
            type: 'doughnut',
            data: {
                labels: etiquetasPagos,
                datasets: [{
                    label: 'Ingresos',
                    data: valoresPagos
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });
    }

    var elementoProductos = document.getElementById('graficoProductos');

    if (elementoProductos) {
        new Chart(elementoProductos, {
            type: 'bar',
            data: {
                labels: etiquetasProductos,
                datasets: [{
                    label: 'Unidades vendidas',
                    data: valoresProductos
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    }
})();
</script>

</body>
</html>
