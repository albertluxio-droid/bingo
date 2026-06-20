<?php
session_start();
require_once 'config.php';

// ============================================
// INICIALIZACIÓN DEL JUEGO (si no existe en BD)
// ============================================
$pdo->exec("CREATE TABLE IF NOT EXISTS bingo_juego_actual (
    id INT PRIMARY KEY,
    bolas_sacadas TEXT,
    bola_actual INT,
    estado VARCHAR(20) DEFAULT 'activo'
)");

$stmt = $pdo->query("SELECT * FROM bingo_juego_actual WHERE id = 1");
$juego = $stmt->fetch();

if (!$juego) {
    $pdo->exec("INSERT INTO bingo_juego_actual (id, bolas_sacadas, bola_actual, estado) 
                VALUES (1, '[]', NULL, 'activo')");
    $juego = ['bolas_sacadas' => '[]', 'bola_actual' => null, 'estado' => 'activo'];
}

$bolasSacadas = json_decode($juego['bolas_sacadas'], true) ?? [];
$bolaActual = $juego['bola_actual'];

// ============================================
// ACCIONES DEL ADMIN
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    if ($accion === 'sacar_bola') {
        if (count($bolasSacadas) < 90) {
            $disponibles = array_diff(range(1, 90), $bolasSacadas);
            $disponibles = array_values($disponibles);
            shuffle($disponibles);
            $nuevaBola = $disponibles[0];
            $bolasSacadas[] = $nuevaBola;
            $bolaActual = $nuevaBola;
            
            $stmt = $pdo->prepare("UPDATE bingo_juego_actual SET bolas_sacadas = ?, bola_actual = ? WHERE id = 1");
            $stmt->execute([json_encode($bolasSacadas), $bolaActual]);
        }
    }
    
    if ($accion === 'reiniciar') {
        $pdo->exec("UPDATE bingo_juego_actual SET bolas_sacadas = '[]', bola_actual = NULL, estado = 'activo' WHERE id = 1");
        $pdo->exec("TRUNCATE TABLE " . TABLA_JUGADORES);
        $pdo->exec("TRUNCATE TABLE " . TABLA_CARTONES);
        header('Location: admin.php');
        exit;
    }
}

// ============================================
// OBTENER JUGADORES Y CARTONES
// ============================================
$stmt = $pdo->query("SELECT j.*, c.numeros_carton, c.id as carton_id 
                     FROM " . TABLA_JUGADORES . " j
                     LEFT JOIN " . TABLA_CARTONES . " c ON j.id = c.jugador_id
                     ORDER BY j.fecha_registro");
$jugadores = $stmt->fetchAll();

$totalJugadores = count($jugadores);
$totalCartones = 0;
foreach ($jugadores as $j) {
    if ($j['numeros_carton']) $totalCartones++;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>🎱 Admin Bingo</title>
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
    h1 { text-align: center; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); }
    
    .contenedor { max-width: 1200px; margin: 0 auto; }
    
    .panel {
        background: rgba(0,0,0,0.3);
        padding: 20px;
        border-radius: 15px;
        margin-bottom: 20px;
    }
    
    .bola-actual {
        display: inline-block;
        width: 120px;
        height: 120px;
        line-height: 120px;
        border-radius: 50%;
        background: radial-gradient(circle at 30% 30%, #ffeb3b, #f57c00);
        color: #000;
        font-size: 48px;
        font-weight: bold;
        box-shadow: 0 0 30px rgba(255,235,59,0.8);
        margin: 10px;
        animation: pulse 1s infinite alternate;
    }
    @keyframes pulse {
        from { transform: scale(1); }
        to { transform: scale(1.05); }
    }
    
    .bolas-sacadas {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        justify-content: center;
        margin-top: 15px;
        max-height: 200px;
        overflow-y: auto;
        padding: 10px;
        background: rgba(0,0,0,0.2);
        border-radius: 10px;
    }
    .bola-mini {
        width: 35px;
        height: 35px;
        line-height: 35px;
        border-radius: 50%;
        background: #fff;
        color: #000;
        font-weight: bold;
        font-size: 14px;
    }
    .bola-mini.ultima {
        background: #ffeb3b;
        transform: scale(1.2);
    }
    
    button {
        padding: 12px 25px;
        margin: 5px;
        font-size: 16px;
        font-weight: bold;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.3s;
    }
    .btn-sacar { background: #4caf50; color: white; }
    .btn-sacar:hover { background: #388e3c; }
    .btn-reset { background: #f44336; color: white; }
    
    .stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin: 20px 0;
    }
    .stat-card {
        background: rgba(255,255,255,0.1);
        padding: 15px;
        border-radius: 10px;
        text-align: center;
    }
    .stat-number {
        font-size: 32px;
        font-weight: bold;
        color: #ffeb3b;
    }
    
    .jugadores-lista {
        background: rgba(255,255,255,0.95);
        color: #000;
        border-radius: 10px;
        padding: 15px;
        margin-top: 20px;
    }
    .jugador-item {
        padding: 10px;
        border-bottom: 1px solid #ddd;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }
    .jugador-item:last-child { border-bottom: none; }
    .carton-badge {
        background: #4caf50;
        color: white;
        padding: 3px 8px;
        border-radius: 12px;
        font-size: 12px;
    }
    .sin-carton {
        background: #f44336;
        color: white;
        padding: 3px 8px;
        border-radius: 12px;
        font-size: 12px;
    }
    
    .qr-info {
        text-align: center;
        padding: 20px;
        background: rgba(255,255,255,0.95);
        color: #000;
        border-radius: 10px;
        margin-top: 20px;
    }
</style>
</head>
<body>
<div class="contenedor">
    <h1>🎱 Panel de Administración</h1>
    
    <!-- BOLILLERO -->
    <div class="panel" style="text-align: center;">
        <h2>Bolillero</h2>
        <div>
            <?php if ($bolaActual): ?>
                <div class="bola-actual"><?= $bolaActual ?></div>
            <?php else: ?>
                <div class="bola-actual" style="background: #555; color: #999; animation: none;">?</div>
            <?php endif; ?>
        </div>
        <div style="margin: 10px;">
            Bolas sacadas: <?= count($bolasSacadas) ?> / 90
        </div>
        
        <div class="bolas-sacadas">
            <?php foreach ($bolasSacadas as $i => $bola): ?>
                <div class="bola-mini <?= $i === count($bolasSacadas)-1 ? 'ultima' : '' ?>">
                    <?= $bola ?>
                </div>
            <?php endforeach; ?>
        </div>
        
        <form method="POST" style="margin-top: 20px;">
            <input type="hidden" name="accion" value="sacar_bola">
            <button type="submit" class="btn-sacar" <?= count($bolasSacadas) >= 90 ? 'disabled' : '' ?>>
                🎲 Sacar Bola
            </button>
        </form>
    </div>
    
    <!-- ESTADÍSTICAS -->
    <div class="stats">
        <div class="stat-card">
            <div class="stat-number"><?= $totalJugadores ?></div>
            <div>Jugadores</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= $totalCartones ?></div>
            <div>Cartones Asignados</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= count($bolasSacadas) ?></div>
            <div>Bolas Sacadas</div>
        </div>
    </div>
    
    <!-- INFORMACIÓN QR -->
    <div class="qr-info">
        <h3>📱 Acceso para Jugadores</h3>
        <p>Los jugadores deben escanear este QR o visitar:</p>
        <p style="font-size: 18px; font-weight: bold; color: #1e3c72;">
            <?= (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] ?>/movil.php
        </p>
        <p>Cada jugador ingresará su nombre para recibir su cartón automáticamente.</p>
    </div>
    
    <!-- LISTA DE JUGADORES -->
    <div class="jugadores-lista">
        <h3>👥 Jugadores Conectados</h3>
        <?php if (empty($jugadores)): ?>
            <p style="text-align: center; color: #666;">No hay jugadores conectados aún</p>
        <?php else: ?>
            <?php foreach ($jugadores as $j): ?>
                <div class="jugador-item">
                    <div>
                        <strong><?= htmlspecialchars($j['nombre']) ?></strong>
                        <br><small style="color: #666;">ID: <?= $j['id'] ?></small>
                    </div>
                    <?php if ($j['numeros_carton']): ?>
                        <span class="carton-badge">✓ Cartón Asignado</span>
                    <?php else: ?>
                        <span class="sin-carton">Sin cartón</span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- REINICIAR -->
    <div style="text-align: center; margin-top: 30px;">
        <form method="POST" onsubmit="return confirm('¿Seguro que deseas reiniciar todo el juego?')">
            <input type="hidden" name="accion" value="reiniciar">
            <button type="submit" class="btn-reset">🔄 Reiniciar Juego</button>
        </form>
    </div>
</div>

<script>
// Auto-refresh cada 5 segundos
setTimeout(() => location.reload(), 5000);
</script>
</body>
</html>
