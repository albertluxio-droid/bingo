<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    if ($accion === 'eliminar') {
        $id = (int)$_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM cartones WHERE id = ?");
        $stmt->execute([$id]);
    }
    
    if ($accion === 'reset_cartones') {
        $pdo->exec("DELETE FROM cartones");
        $pdo->exec("ALTER TABLE cartones AUTO_INCREMENT = 1");
    }
    
    header('Location: cartones.php');
    exit;
}

$cartones = $pdo->query("
    SELECT c.*, COALESCE(j.nombre, 'Sin asignar') as jugador_nombre
    FROM cartones c
    LEFT JOIN jugadores j ON j.id = c.jugador_id
    ORDER BY 
        CASE WHEN c.jugador_id IS NULL THEN 0 ELSE 1 END,
        c.numero_carton
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>📄 Todos los Cartones</title>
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
    .contenedor { max-width: 1300px; margin: 0 auto; }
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
    
    button {
        padding: 10px 20px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
    }
    .btn-del { background: #f44336; color: white; padding: 6px 12px; }
    .btn-edit { background: #2196f3; color: white; padding: 6px 12px; margin-right: 5px; }
    .btn-reset { background: #ff9800; color: white; }
    
    .cartones-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
        gap: 20px;
    }
    .carton {
        background: #fff;
        color: #000;
        border-radius: 10px;
        padding: 15px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        position: relative;
    }
    .carton.disponible {
        border: 3px dashed #4caf50;
    }
    .carton-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 10px;
        flex-wrap: wrap;
        gap: 5px;
    }
    .carton h3 { margin: 0; color: #1e3c72; }
    .numero-carton {
        background: #ff9800;
        color: white;
        padding: 5px 15px;
        border-radius: 20px;
        font-weight: bold;
        font-size: 16px;
    }
    .jugador-tag {
        background: #2196f3;
        color: white;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 12px;
    }
    .jugador-tag.sin-dueno {
        background: #4caf50;
    }
    .tipo-tag {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 11px;
    }
    .tipo-manual { background: #9c27b0; color: white; }
    .tipo-auto { background: #607d8b; color: white; }
    .estado-tag {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: bold;
    }
    .estado-disponible { background: #4caf50; color: white; }
    .estado-activo { background: #2196f3; color: white; }
    .estado-linea { background: #ff9800; color: white; }
    .estado-bingo { background: #f44336; color: white; }
    
    table { width: 100%; border-collapse: collapse; }
    td {
        border: 1px solid #ccc;
        text-align: center;
        padding: 10px;
        font-size: 18px;
        font-weight: bold;
        width: 11%;
    }
    td.vacio { background: #f5f5f5; }
    .info { text-align: center; opacity: 0.9; }
    
    .acciones {
        text-align: right;
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #eee;
    }
</style>
</head>
<body>
<div class="contenedor">
    <h1>📄 Todos los Cartones</h1>
    
    <div class="nav">
        <a href="jugadores.php">Jugadores</a>
        <a href="cargar_cartones.php">Cargar Cartones</a>
        <a href="cartones.php" class="activo">Ver Cartones</a>
        <a href="elegir_carton.php">🎟️ Elegir Cartón</a>
        <a href="bingo.php">🎱 Jugar</a>
    </div>
    
    <div class="panel">
        <h3>
            Cartones registrados (<?= count($cartones) ?>)
            <?php if (!empty($cartones)): ?>
            <form method="POST" style="display:inline; float:right;" 
                  onsubmit="return confirm('¿Eliminar TODOS los cartones?')">
                <input type="hidden" name="accion" value="reset_cartones">
                <button type="submit" class="btn-reset">🗑️ Eliminar todos</button>
            </form>
            <?php endif; ?>
        </h3>
        
        <?php if (empty($cartones)): ?>
            <p class="info">No hay cartones registrados aún.</p>
            <p class="info">
                <a href="cargar_cartones.php" style="color:#ffeb3b;">→ Ir a cargar cartones</a>
            </p>
        <?php else: ?>
        <div class="cartones-grid">
            <?php foreach ($cartones as $c): 
                $datos = json_decode($c['datos_json'], true);
                $estadoClase = 'estado-' . $c['estado'];
                $estadoTexto = ucfirst($c['estado']);
                if ($c['estado'] === 'ganador_linea') $estadoTexto = '🏆 LÍNEA';
                if ($c['estado'] === 'ganador_bingo') $estadoTexto = '🎉 BINGO!';
                
                $cartonClase = $c['jugador_id'] === null ? 'disponible' : '';
                $tieneJugador = $c['jugador_id'] !== null;
            ?>
            <div class="carton <?= $cartonClase ?>">
                <div class="carton-header">
                    <span class="numero-carton">#<?= htmlspecialchars($c['numero_carton']) ?></span>
                    <?php if ($tieneJugador): ?>
                        <span class="jugador-tag">👤 <?= htmlspecialchars($c['jugador_nombre']) ?></span>
                    <?php else: ?>
                        <span class="jugador-tag sin-dueno">🆓 Disponible</span>
                    <?php endif; ?>
                    <span class="tipo-tag tipo-<?= $c['tipo'] ?>"><?= $c['tipo'] === 'manual' ? '✍️' : '🎲' ?></span>
                    <span class="estado-tag <?= $estadoClase ?>"><?= $estadoTexto ?></span>
                </div>
                <table>
                    <?php for ($fila = 0; $fila < 3; $fila++): ?>
                        <tr>
                            <?php for ($col = 0; $col < 9; $col++): 
                                $num = $datos[$fila][$col] ?? null;
                            ?>
                                <td class="<?= $num === null ? 'vacio' : '' ?>">
                                    <?= $num !== null ? $num : '' ?>
                                </td>
                            <?php endfor; ?>
                        </tr>
                    <?php endfor; ?>
                </table>
                <div class="acciones">
                    <a href="editar_carton.php?id=<?= $c['id'] ?>" 
                       style="display:inline-block;padding:6px 12px;background:#2196f3;color:white;text-decoration:none;border-radius:5px;font-weight:bold;font-size:12px;">
                        ✏️ Editar
                    </a>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('¿Eliminar este cartón?')">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= $c['id'] ?>">
                        <button type="submit" class="btn-del">🗑️ Eliminar</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>