<?php
session_start();
require_once 'config.php';

$tablaJugadores = TABLA_JUGADORES;
$tablaCartones = TABLA_CARTONES;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    if ($accion === 'agregar') {
        $nombre = trim($_POST['nombre']);
        if (!empty($nombre)) {
            $stmt = $pdo->prepare("INSERT INTO $tablaJugadores (nombre) VALUES (?)");
            $stmt->execute([$nombre]);
        }
    }
    
    if ($accion === 'eliminar') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM $tablaJugadores WHERE id = ?");
        $stmt->execute([$id]);
    }
    
    if ($accion === 'toggle') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("UPDATE $tablaJugadores SET activo = NOT activo WHERE id = ?");
        $stmt->execute([$id]);
    }
    
    header('Location: jugadores.php');
    exit;
}

$jugadores = $pdo->query("
    SELECT j.*, COUNT(c.id) as total_cartones
    FROM $tablaJugadores j
    LEFT JOIN $tablaCartones c ON c.jugador_id = j.id
    GROUP BY j.id
    ORDER BY j.activo DESC, j.nombre
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>👥 Gestión de Jugadores</title>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: 'Segoe UI', Arial, sans-serif;
        background: linear-gradient(135deg, #1e3c72, #2a5298);
        color: #fff;
        margin: 0;
        padding: 20px;
        min-height: 100vh;
    }
    .contenedor { max-width: 900px; margin: 0 auto; }
    h1 { text-align: center; }
    .nav { text-align: center; margin-bottom: 20px; }
    .nav a {
        display: inline-block;
        padding: 10px 20px;
        margin: 5px;
        background: rgba(255,255,255,0.2);
        color: white;
        text-decoration: none;
        border-radius: 8px;
    }
    .nav a.activo { background: rgba(255,255,255,0.4); }
    .panel {
        background: rgba(0,0,0,0.3);
        padding: 20px;
        border-radius: 15px;
        margin-bottom: 20px;
    }
    form.inline { display: inline-block; }
    input[type="text"] {
        padding: 10px;
        border: none;
        border-radius: 5px;
        font-size: 16px;
        width: 300px;
    }
    button {
        padding: 10px 20px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
    }
    .btn-add { background: #4caf50; color: white; }
    .btn-del { background: #f44336; color: white; padding: 6px 12px; }
    .btn-toggle { background: #ff9800; color: white; padding: 6px 12px; }
    table {
        width: 100%;
        border-collapse: collapse;
        background: rgba(255,255,255,0.1);
        border-radius: 8px;
        overflow: hidden;
    }
    th, td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    th { background: rgba(0,0,0,0.3); }
    .inactivo { opacity: 0.5; }
    .badge {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 12px;
        background: #4caf50;
    }
    .badge.off { background: #999; }
</style>
</head>
<body>
<div class="contenedor">
    <h1>👥 Gestión de Jugadores</h1>
    
    <div class="nav">
        <a href="jugadores.php" class="activo">Jugadores</a>
        <a href="cargar_cartones.php">Cargar Cartones</a>
        <a href="cartones.php">Ver Cartones</a>
        <a href="elegir_carton.php">🎟️ Elegir Cartón</a>
        <a href="bingo.php">🎱 Jugar</a>
    </div>
    
    <div class="panel">
        <h3>Agregar nuevo jugador</h3>
        <form method="POST">
            <input type="hidden" name="accion" value="agregar">
            <input type="text" name="nombre" placeholder="Nombre del jugador" required>
            <button type="submit" class="btn-add">➕ Agregar</button>
        </form>
    </div>
    
    <div class="panel">
        <h3>Jugadores registrados (<?= count($jugadores) ?>)</h3>
        <?php if (empty($jugadores)): ?>
            <p>No hay jugadores registrados aún.</p>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Cartones</th>
                    <th>Estado</th>
                    <th>Registro</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jugadores as $j): ?>
                <tr class="<?= $j['activo'] ? '' : 'inactivo' ?>">
                    <td>#<?= $j['id'] ?></td>
                    <td><strong><?= htmlspecialchars($j['nombre']) ?></strong></td>
                    <td><?= $j['total_cartones'] ?> 📄</td>
                    <td>
                        <span class="badge <?= $j['activo'] ? '' : 'off' ?>">
                            <?= $j['activo'] ? 'Activo' : 'Inactivo' ?>
                        </span>
                    </td>
                    <td><?= date('d/m/Y H:i', strtotime($j['fecha_registro'])) ?></td>
                    <td>
                        <form method="POST" class="inline">
                            <input type="hidden" name="accion" value="toggle">
                            <input type="hidden" name="id" value="<?= $j['id'] ?>">
                            <button type="submit" class="btn-toggle">
                                <?= $j['activo'] ? '⏸️' : '▶️' ?>
                            </button>
                        </form>
                        <form method="POST" class="inline" onsubmit="return confirm('¿Eliminar jugador?')">
                            <input type="hidden" name="accion" value="eliminar">
                            <input type="hidden" name="id" value="<?= $j['id'] ?>">
                            <button type="submit" class="btn-del">🗑️</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
</body>
</html>