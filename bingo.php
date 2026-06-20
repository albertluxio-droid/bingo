<?php
session_start();
require_once 'config.php';

// ============================================
// INICIALIZACIÓN DEL JUEGO
// ============================================
if (!isset($_SESSION['bolillero'])) {
    $_SESSION['bolillero'] = range(1, 90);
    shuffle($_SESSION['bolillero']);
    $_SESSION['sacadas'] = [];
    $_SESSION['indice'] = 0;
}
if (!isset($_SESSION['avisos'])) {
    $_SESSION['avisos'] = [];
}

// ============================================
// FUNCIÓN: Verificar TODOS los cartones automáticamente
// ============================================
function verificarTodosLosCartones($pdo, $sacadas) {
    $ganadores = [];
    
    $stmt = $pdo->query("
        SELECT c.*, j.nombre as jugador_nombre
        FROM cartones c
        JOIN jugadores j ON j.id = c.jugador_id
        WHERE j.activo = 1
    ");
    
    while ($carton = $stmt->fetch()) {
        $datos = json_decode($carton['datos_json'], true);
        
        // Obtener números marcados de este cartón
        $marcados_carton = [];
        foreach ($datos as $fila) {
            foreach ($fila as $num) {
                if ($num !== null && in_array($num, $sacadas)) {
                    $marcados_carton[] = $num;
                }
            }
        }
        
        $ultima_bola = end($sacadas);
        
        // Verificar BINGO (cartón completo)
        if (verificarBingo($datos, $marcados_carton)) {
            if ($carton['estado'] !== 'ganador_bingo') {
                $pdo->prepare("UPDATE cartones SET estado = 'ganador_bingo' WHERE id = ?")
                    ->execute([$carton['id']]);
                $pdo->prepare("INSERT INTO jugadas (jugador_id, carton_id, tipo, numero_bola) VALUES (?, ?, 'bingo', ?)")
                    ->execute([$carton['jugador_id'], $carton['id'], $ultima_bola]);
                
                $ganadores[] = [
                    'tipo' => 'bingo',
                    'jugador' => $carton['jugador_nombre'],
                    'carton' => $carton['numero_carton'],
                    'bola' => $ultima_bola,
                    'timestamp' => time()
                ];
            }
        }
        // Verificar LÍNEA
        elseif (verificarLinea($datos, $marcados_carton)) {
            if ($carton['estado'] === 'activo') {
                $filaGanadora = detectarFilaLinea($datos, $marcados_carton);
                
                $pdo->prepare("UPDATE cartones SET estado = 'ganador_linea' WHERE id = ?")
                    ->execute([$carton['id']]);
                $pdo->prepare("INSERT INTO jugadas (jugador_id, carton_id, tipo, numero_bola) VALUES (?, ?, 'linea', ?)")
                    ->execute([$carton['jugador_id'], $carton['id'], $ultima_bola]);
                
                $ganadores[] = [
                    'tipo' => 'linea',
                    'jugador' => $carton['jugador_nombre'],
                    'carton' => $carton['numero_carton'],
                    'bola' => $ultima_bola,
                    'fila' => $filaGanadora,
                    'timestamp' => time()
                ];
            }
        }
    }
    
    return $ganadores;
}

// ============================================
// PROCESAR ACCIONES
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    // SACAR BOLA MANUAL
    if ($accion === 'sacar_manual') {
        $bola = (int)($_POST['numero_bola'] ?? 0);
        
        if ($bola < 1 || $bola > 90) {
            $_SESSION['error'] = '⚠️ El número debe estar entre 1 y 90';
        } elseif (in_array($bola, $_SESSION['sacadas'])) {
            $_SESSION['error'] = "⚠️ La bola $bola ya fue sacada";
        } else {
            $_SESSION['sacadas'][] = $bola;
            $_SESSION['indice']++;
            
            $ganadores = verificarTodosLosCartones($pdo, $_SESSION['sacadas']);
            if (!empty($ganadores)) {
                $_SESSION['avisos'] = array_merge($_SESSION['avisos'], $ganadores);
            }
        }
    }
    
    // SACAR BOLA ALEATORIA
    if ($accion === 'sacar_aleatoria') {
        if ($_SESSION['indice'] < 90) {
            $bola = $_SESSION['bolillero'][$_SESSION['indice']];
            $_SESSION['sacadas'][] = $bola;
            $_SESSION['indice']++;
            
            $ganadores = verificarTodosLosCartones($pdo, $_SESSION['sacadas']);
            if (!empty($ganadores)) {
                $_SESSION['avisos'] = array_merge($_SESSION['avisos'], $ganadores);
            }
        }
    }
    
    // DESHACER ÚLTIMA BOLA
    if ($accion === 'deshacer') {
        if (!empty($_SESSION['sacadas'])) {
            array_pop($_SESSION['sacadas']);
            $_SESSION['indice'] = max(0, $_SESSION['indice'] - 1);
        }
    }
    
    // ⭐ NUEVO JUEGO - Solo reinicia el bolillero y marcas
    if ($accion === 'nuevo_juego') {
        // Reiniciar bolillero
        $_SESSION['bolillero'] = range(1, 90);
        shuffle($_SESSION['bolillero']);
        $_SESSION['sacadas'] = [];
        $_SESSION['indice'] = 0;
        $_SESSION['avisos'] = [];
        
        // ⭐ RESETEAR ESTADOS DE CARTONES A "ACTIVO" (solo los asignados)
        $pdo->exec("UPDATE cartones SET estado = 'activo' WHERE jugador_id IS NOT NULL AND estado IN ('ganador_linea', 'ganador_bingo')");
        
        $_SESSION['mensaje_exito'] = "🆕 ¡Nuevo juego iniciado! Los cartones han sido reseteados.";
    }
    
    // ⭐ REINICIAR TODO - Borra también el historial de jugadas
    if ($accion === 'reiniciar_todo') {
        // Reiniciar bolillero
        $_SESSION['bolillero'] = range(1, 90);
        shuffle($_SESSION['bolillero']);
        $_SESSION['sacadas'] = [];
        $_SESSION['indice'] = 0;
        $_SESSION['avisos'] = [];
        
        // Resetear estados de cartones
        $pdo->exec("UPDATE cartones SET estado = 'activo' WHERE jugador_id IS NOT NULL AND estado IN ('ganador_linea', 'ganador_bingo')");
        
        // ⭐ BORRAR historial de jugadas de la partida anterior
        $pdo->exec("DELETE FROM jugadas");
        $pdo->exec("ALTER TABLE jugadas AUTO_INCREMENT = 1");
        
        $_SESSION['mensaje_exito'] = "🔄 ¡Todo reiniciado! Bolillero, cartones e historial limpios.";
    }
    
    // CERRAR AVISO
    if ($accion === 'cerrar_aviso') {
        $_SESSION['avisos'] = [];
    }
    
    header('Location: bingo.php');
    exit;
}

// ============================================
// OBTENER DATOS PARA MOSTRAR
// ============================================
$cartones = $pdo->query("
    SELECT c.*, j.nombre as jugador_nombre
    FROM cartones c
    JOIN jugadores j ON j.id = c.jugador_id
    WHERE j.activo = 1
    ORDER BY j.nombre, c.numero_carton
")->fetchAll();

$jugadas = $pdo->query("
    SELECT ju.*, j.nombre as jugador_nombre, c.numero_carton
    FROM jugadas ju
    JOIN jugadores j ON j.id = ju.jugador_id
    JOIN cartones c ON c.id = ju.carton_id
    ORDER BY ju.fecha_jugada DESC
")->fetchAll();

$ganadoresLinea = $pdo->query("
    SELECT j.nombre, c.numero_carton, ju.numero_bola, ju.fecha_jugada
    FROM jugadas ju
    JOIN jugadores j ON j.id = ju.jugador_id
    JOIN cartones c ON c.id = ju.carton_id
    WHERE ju.tipo = 'linea'
    ORDER BY ju.fecha_jugada DESC
")->fetchAll();

$ganadoresBingo = $pdo->query("
    SELECT j.nombre, c.numero_carton, ju.numero_bola, ju.fecha_jugada
    FROM jugadas ju
    JOIN jugadores j ON j.id = ju.jugador_id
    JOIN cartones c ON c.id = ju.carton_id
    WHERE ju.tipo = 'bingo'
    ORDER BY ju.fecha_jugada DESC
")->fetchAll();

$ultimaBola = !empty($_SESSION['sacadas']) ? end($_SESSION['sacadas']) : null;
$error = $_SESSION['error'] ?? '';
$mensajeExito = $_SESSION['mensaje_exito'] ?? '';
$avisos = $_SESSION['avisos'];
$_SESSION['error'] = '';
$_SESSION['mensaje_exito'] = '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>🎱 Bingo - Juego en Vivo</title>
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
    
    /* 🏆 BANNER DE GANADORES */
    .banner-ganadores {
        background: linear-gradient(90deg, #ff9800, #f57c00);
        padding: 15px 20px;
        border-radius: 10px;
        margin-bottom: 20px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    }
    .banner-ganadores.bingo-banner {
        background: linear-gradient(90deg, #ffd700, #ff8c00);
    }
    .banner-ganadores h3 { margin: 0 0 10px 0; font-size: 20px; }
    .banner-ganadores .lista-ganadores {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
    .ganador-chip {
        background: rgba(255,255,255,0.25);
        padding: 8px 15px;
        border-radius: 20px;
        font-weight: bold;
        font-size: 14px;
    }
    
    /* Bolillero */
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
        animation: pulse 1s infinite alternate;
    }
    @keyframes pulse {
        from { transform: scale(1); }
        to { transform: scale(1.05); }
    }
    .bola-actual.vacia { background: #555; color: #999; animation: none; }
    
    .bolas-sacadas {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        justify-content: center;
        margin-top: 15px;
        max-height: 180px;
        overflow-y: auto;
        padding: 10px;
        background: rgba(0,0,0,0.2);
        border-radius: 10px;
    }
    .bola-mini {
        width: 35px; height: 35px; line-height: 35px;
        border-radius: 50%;
        background: #fff; color: #000;
        font-weight: bold; font-size: 14px;
    }
    .bola-mini.ultima { background: #ffeb3b; transform: scale(1.2); }
    
    /* Ingreso manual */
    .ingreso-manual {
        background: rgba(255,255,255,0.1);
        padding: 20px;
        border-radius: 10px;
        margin: 20px 0;
        text-align: center;
    }
    .ingreso-manual h3 { margin: 0 0 15px 0; color: #ffeb3b; }
    .ingreso-manual input[type="number"] {
        width: 120px;
        padding: 12px;
        font-size: 24px;
        font-weight: bold;
        text-align: center;
        border: 3px solid #ffeb3b;
        border-radius: 10px;
        background: white;
        color: #000;
    }
    
    /* Botones */
    .botones { text-align: center; margin: 20px 0; }
    button {
        padding: 12px 25px;
        margin: 5px;
        font-size: 16px;
        font-weight: bold;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s;
    }
    button:hover { transform: translateY(-2px); }
    .btn-sacar { background: #4caf50; color: white; }
    .btn-aleatorio { background: #2196f3; color: white; }
    .btn-deshacer { background: #ff9800; color: white; }
    .btn-nuevo { background: #00bcd4; color: white; }
    .btn-reset { background: #f44336; color: white; }
    button:disabled { background: #666; cursor: not-allowed; transform: none; }
    
    .mensaje-error {
        background: #f44336;
        color: white;
        padding: 12px 20px;
        border-radius: 8px;
        margin: 10px auto;
        max-width: 500px;
        text-align: center;
        font-weight: bold;
    }
    .mensaje-exito {
        background: #4caf50;
        color: white;
        padding: 15px 25px;
        border-radius: 8px;
        margin: 15px auto;
        max-width: 600px;
        text-align: center;
        font-weight: bold;
        font-size: 18px;
        animation: slideDown 0.5s;
    }
    @keyframes slideDown {
        from { transform: translateY(-30px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }
    
    /* Cartones */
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
    .carton.ganador-linea {
        box-shadow: 0 0 30px #ff9800, 0 5px 15px rgba(0,0,0,0.3);
        border: 3px solid #ff9800;
    }
    .carton.ganador-bingo {
        box-shadow: 0 0 30px #ffd700, 0 5px 15px rgba(0,0,0,0.3);
        border: 3px solid #ffd700;
        animation: glowBingo 1.5s infinite alternate;
    }
    @keyframes glowBingo {
        from { box-shadow: 0 0 30px #ffd700, 0 5px 15px rgba(0,0,0,0.3); }
        to { box-shadow: 0 0 50px #ffd700, 0 0 80px #ff8c00, 0 5px 15px rgba(0,0,0,0.3); }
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
    .numero-carton-tag {
        background: #ff9800;
        color: white;
        padding: 4px 12px;
        border-radius: 15px;
        font-weight: bold;
        font-size: 14px;
    }
    .jugador-tag {
        background: #2196f3;
        color: white;
        padding: 3px 10px;
        border-radius: 12px;
        font-size: 12px;
    }
    .estado-tag {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: bold;
    }
    .estado-activo { background: #4caf50; color: white; }
    .estado-linea { background: #ff9800; color: white; }
    .estado-bingo { background: #f44336; color: white; }
    
    .carton table { width: 100%; border-collapse: collapse; }
    .carton td {
        border: 1px solid #ccc;
        text-align: center;
        padding: 10px;
        font-size: 20px;
        font-weight: bold;
        width: 11%;
    }
    .carton td.vacio { background: #f5f5f5; }
    .carton td.marcado { background: #ff5722; color: white; }
    .carton td.sacada { background: #c8e6c9; }
    
    /* Historial */
    table.historial {
        width: 100%;
        border-collapse: collapse;
        background: rgba(255,255,255,0.1);
        border-radius: 8px;
        overflow: hidden;
    }
    table.historial th, table.historial td {
        padding: 10px;
        text-align: left;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    table.historial th { background: rgba(0,0,0,0.3); }
    .tipo-linea { background: #ff9800; color: white; padding: 3px 10px; border-radius: 10px; font-size: 12px; font-weight: bold; }
    .tipo-bingo { background: #f44336; color: white; padding: 3px 10px; border-radius: 10px; font-size: 12px; font-weight: bold; }
    
    .info { text-align: center; opacity: 0.9; margin: 10px; }
    
    .teclado-rapido {
        display: grid;
        grid-template-columns: repeat(10, 1fr);
        gap: 4px;
        max-width: 600px;
        margin: 15px auto;
    }
    .teclado-rapido button {
        padding: 8px;
        margin: 0;
        font-size: 14px;
        background: rgba(255,255,255,0.15);
        color: white;
        border: 1px solid rgba(255,255,255,0.3);
    }
    .teclado-rapido button:hover { background: rgba(255,255,255,0.3); }
    .teclado-rapido button.ya-sacada {
        background: rgba(76,175,80,0.4);
        cursor: not-allowed;
        opacity: 0.5;
    }
    
    /* 🎉 GRAN CARTEL DE GANADOR */
    .modal-overlay {
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0,0,0,0.95);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 9999;
        animation: fadeIn 0.3s;
    }
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    .modal-aviso {
        background: linear-gradient(135deg, #fff, #f5f5f5);
        color: #000;
        border-radius: 30px;
        padding: 60px 80px;
        text-align: center;
        box-shadow: 0 30px 100px rgba(0,0,0,0.8);
        animation: zoomIn 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
        max-width: 700px;
        position: relative;
        overflow: hidden;
    }
    @keyframes zoomIn {
        from { transform: scale(0.3) rotate(-10deg); opacity: 0; }
        to { transform: scale(1) rotate(0); opacity: 1; }
    }
    .modal-aviso.bingo { background: linear-gradient(135deg, #ffd700, #ff8c00); }
    .modal-aviso.linea { background: linear-gradient(135deg, #ff9800, #e65100); }
    
    .modal-aviso .emoji {
        font-size: 150px;
        animation: bounce 1s infinite;
        display: block;
        margin-bottom: 10px;
    }
    @keyframes bounce {
        0%, 100% { transform: translateY(0) scale(1); }
        50% { transform: translateY(-30px) scale(1.1); }
    }
    
    .modal-aviso h2 {
        font-size: 90px;
        margin: 10px 0;
        text-transform: uppercase;
        letter-spacing: 10px;
        text-shadow: 5px 5px 0 rgba(0,0,0,0.3);
        color: white;
        animation: parpadeo 1s infinite;
    }
    @keyframes parpadeo {
        0%, 100% { opacity: 1; }
        50% { opacity: 0.7; }
    }
    
    .modal-aviso .mensaje-principal {
        font-size: 32px;
        margin: 20px 0 10px 0;
        color: white;
        font-weight: bold;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
    }
    .modal-aviso .mensaje-principal strong {
        font-size: 48px;
        display: block;
        margin-top: 10px;
        background: rgba(0,0,0,0.2);
        padding: 15px 30px;
        border-radius: 20px;
    }
    .modal-aviso .detalle {
        font-size: 24px;
        margin: 10px 0;
        color: white;
        font-weight: bold;
    }
    .modal-aviso .bola-ganadora {
        display: inline-block;
        width: 110px;
        height: 110px;
        line-height: 110px;
        border-radius: 50%;
        background: white;
        color: #000;
        font-size: 50px;
        font-weight: bold;
        margin: 20px 0;
        box-shadow: 0 10px 30px rgba(0,0,0,0.5);
        animation: pulse 1s infinite alternate;
    }
    .modal-aviso .btn-cerrar {
        background: white;
        color: #333;
        padding: 20px 60px;
        font-size: 24px;
        font-weight: bold;
        border: none;
        border-radius: 35px;
        cursor: pointer;
        margin-top: 30px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        transition: all 0.2s;
    }
    .modal-aviso .btn-cerrar:hover {
        transform: scale(1.1);
        background: #fff9c4;
    }
    
    /* Panel de control de reinicio */
    .panel-reinicio {
        background: linear-gradient(135deg, rgba(255,152,0,0.2), rgba(244,67,54,0.2));
        border: 2px solid rgba(255,152,0,0.5);
        padding: 20px;
        border-radius: 15px;
        margin: 20px 0;
        text-align: center;
    }
    .panel-reinicio h3 {
        margin: 0 0 15px 0;
        color: #ffeb3b;
    }
    .panel-reinicio .descripcion {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
        margin-bottom: 20px;
        text-align: left;
    }
    .panel-reinicio .opcion {
        background: rgba(0,0,0,0.3);
        padding: 15px;
        border-radius: 10px;
    }
    .panel-reinicio .opcion h4 {
        margin: 0 0 8px 0;
        color: #ffeb3b;
    }
    .panel-reinicio .opcion p {
        margin: 0;
        font-size: 13px;
        opacity: 0.9;
    }
</style>
</head>
<body>
<div class="contenedor">
    <h1>🎱 BINGO - Juego en Vivo</h1>
    
    <div class="nav">
        <a href="jugadores.php">Jugadores</a>
        <a href="cargar_cartones.php">Cargar Cartones</a>
        <a href="cartones.php">Ver Cartones</a>
        <a href="elegir_carton.php">🎟️ Elegir Cartón</a>
        <a href="bingo.php" class="activo">🎱 Jugar</a>
    </div>
    
    <?php if (empty($cartones)): ?>
        <div class="panel" style="text-align:center;">
            <h2>⚠️ No hay cartones asignados</h2>
            <p>Primero carga cartones y asígnalos a los jugadores.</p>
            <a href="cargar_cartones.php" style="display:inline-block;padding:12px 25px;background:#4caf50;color:white;text-decoration:none;border-radius:8px;font-weight:bold;margin:5px;">
                📄 Cargar Cartones
            </a>
            <a href="elegir_carton.php" style="display:inline-block;padding:12px 25px;background:#ff9800;color:white;text-decoration:none;border-radius:8px;font-weight:bold;margin:5px;">
                🎟️ Asignar Cartones
            </a>
        </div>
    <?php else: ?>
    
    <!-- 🏆 BANNER DE GANADORES DE LÍNEA -->
    <?php if (!empty($ganadoresLinea)): ?>
    <div class="banner-ganadores">
        <h3>🏆 Jugadores con LÍNEA:</h3>
        <div class="lista-ganadores">
            <?php foreach ($ganadoresLinea as $g): ?>
                <div class="ganador-chip">
                    👤 <?= htmlspecialchars($g['nombre']) ?> 
                    (Cartón #<?= htmlspecialchars($g['numero_carton']) ?> - Bola <?= $g['numero_bola'] ?>)
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- 🎉 BANNER DE GANADORES DE BINGO -->
    <?php if (!empty($ganadoresBingo)): ?>
    <div class="banner-ganadores bingo-banner">
        <h3>🎉 ¡BINGO! Ganadores:</h3>
        <div class="lista-ganadores">
            <?php foreach ($ganadoresBingo as $g): ?>
                <div class="ganador-chip">
                    🏆 <?= htmlspecialchars($g['nombre']) ?> 
                    (Cartón #<?= htmlspecialchars($g['numero_carton']) ?> - Bola <?= $g['numero_bola'] ?>)
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- MENSAJE DE ÉXITO (nuevo juego / reinicio) -->
    <?php if (!empty($mensajeExito)): ?>
        <div class="mensaje-exito"><?= htmlspecialchars($mensajeExito) ?></div>
    <?php endif; ?>
    
    <!-- BOLILLERO -->
    <div class="panel" style="text-align:center;">
        <h2>Bolillero</h2>
        <?php if ($ultimaBola): ?>
            <div class="bola-actual"><?= $ultimaBola ?></div>
        <?php else: ?>
            <div class="bola-actual vacia">?</div>
        <?php endif; ?>
        <div class="info">Bolas sacadas: <?= count($_SESSION['sacadas']) ?> / 90</div>
        
        <div class="bolas-sacadas">
            <?php foreach ($_SESSION['sacadas'] as $i => $bola): ?>
                <div class="bola-mini <?= $i === count($_SESSION['sacadas'])-1 ? 'ultima' : '' ?>">
                    <?= $bola ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- ERROR -->
    <?php if (!empty($error)): ?>
        <div class="mensaje-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <!-- INGRESO MANUAL -->
    <div class="ingreso-manual">
        <h3>✍️ Ingresar bola manualmente</h3>
        <form method="POST" style="display:inline-block;">
            <input type="hidden" name="accion" value="sacar_manual">
            <input type="number" name="numero_bola" min="1" max="90" 
                   placeholder="1-90" required
                   onkeydown="if(event.key==='Enter') this.form.submit();">
            <button type="submit" class="btn-sacar">✅ Sacar Bola</button>
        </form>
        
        <div class="teclado-rapido">
            <?php for ($n = 1; $n <= 90; $n++): 
                $yaSacada = in_array($n, $_SESSION['sacadas']);
            ?>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="accion" value="sacar_manual">
                    <input type="hidden" name="numero_bola" value="<?= $n ?>">
                    <button type="submit" class="<?= $yaSacada ? 'ya-sacada' : '' ?>" 
                            <?= $yaSacada ? 'disabled' : '' ?>>
                        <?= $n ?>
                    </button>
                </form>
            <?php endfor; ?>
        </div>
    </div>
    
    <!-- BOTONES DE JUEGO -->
    <div class="botones">
        <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="sacar_aleatoria">
            <button type="submit" class="btn-aleatorio" <?= $_SESSION['indice'] >= 90 ? 'disabled' : '' ?>>
                🎲 Aleatoria
            </button>
        </form>
        <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="deshacer">
            <button type="submit" class="btn-deshacer" <?= empty($_SESSION['sacadas']) ? 'disabled' : '' ?>>
                ↩️ Deshacer
            </button>
        </form>
    </div>
    
    <!-- ⭐ PANEL DE CONTROL DE REINICIO -->
    <div class="panel-reinicio">
        <h3>🎮 Control de Partida</h3>
        <div class="descripcion">
            <div class="opcion">
                <h4>🆕 Nuevo Juego</h4>
                <p>Reinicia el bolillero y resetea los cartones a estado "activo". <strong>Conserva el historial</strong> de ganadores anteriores.</p>
            </div>
            <div class="opcion">
                <h4>🔄 Reiniciar Todo</h4>
                <p>Borra <strong>todo</strong>: bolillero, marcas, cartones Y el historial de jugadas. Comienza desde cero absoluto.</p>
            </div>
        </div>
        
        <form method="POST" style="display:inline;" 
              onsubmit="return confirm('🆕 ¿Iniciar NUEVO JUEGO?\n\n• Se mezclará el bolillero\n• Se resetearán los cartones\n• Se conservará el historial de ganadores')">
            <input type="hidden" name="accion" value="nuevo_juego">
            <button type="submit" class="btn-nuevo">🆕 Nuevo Juego</button>
        </form>
        
        <form method="POST" style="display:inline;" 
              onsubmit="return confirm('⚠️ ¿REINICIAR TODO?\n\n• Se borrará el bolillero\n• Se resetearán los cartones\n• Se BORRARÁ el historial de ganadores\n\nEsta acción no se puede deshacer.')">
            <input type="hidden" name="accion" value="reiniciar_todo">
            <button type="submit" class="btn-reset">🔄 Reiniciar Todo</button>
        </form>
    </div>
    
    <!-- CARTONES -->
    <div class="cartones-grid">
        <?php foreach ($cartones as $c): 
            $datos = json_decode($c['datos_json'], true);
            $estadoClase = 'estado-activo'; $estadoTexto = 'Activo';
            $cartonClase = '';
            if ($c['estado'] === 'ganador_linea') { 
                $estadoClase = 'estado-linea'; 
                $estadoTexto = '🏆 LÍNEA'; 
                $cartonClase = 'ganador-linea';
            }
            if ($c['estado'] === 'ganador_bingo') { 
                $estadoClase = 'estado-bingo'; 
                $estadoTexto = '🎉 BINGO!'; 
                $cartonClase = 'ganador-bingo';
            }
        ?>
        <div class="carton <?= $cartonClase ?>">
            <div class="carton-header">
                <div>
                    <span class="numero-carton-tag">🎟️ Cartón #<?= htmlspecialchars($c['numero_carton']) ?></span>
                    <span class="jugador-tag">👤 <?= htmlspecialchars($c['jugador_nombre']) ?></span>
                    <span class="estado-tag <?= $estadoClase ?>"><?= $estadoTexto ?></span>
                </div>
            </div>
            <table>
                <?php for ($fila = 0; $fila < 3; $fila++): ?>
                    <tr>
                        <?php for ($col = 0; $col < 9; $col++): 
                            $num = $datos[$fila][$col] ?? null;
                            if ($num === null): ?>
                                <td class="vacio"></td>
                            <?php else: 
                                $esSacada = in_array($num, $_SESSION['sacadas']);
                                $clase = '';
                                if ($esSacada) $clase = 'sacada';
                            ?>
                                <td class="<?= $clase ?>">
                                    <?= $num ?>
                                </td>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </tr>
                <?php endfor; ?>
            </table>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- HISTORIAL -->
    <?php if (!empty($jugadas)): ?>
    <div class="panel" style="margin-top:20px;">
        <h3>📜 Historial de ganadores (<?= count($jugadas) ?>)</h3>
        <table class="historial">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Jugador</th>
                    <th>Cartón</th>
                    <th>Tipo</th>
                    <th>Bola #</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jugadas as $j): ?>
                <tr>
                    <td><?= date('d/m/Y H:i', strtotime($j['fecha_jugada'])) ?></td>
                    <td><strong><?= htmlspecialchars($j['jugador_nombre']) ?></strong></td>
                    <td>#<?= htmlspecialchars($j['numero_carton']) ?></td>
                    <td>
                        <span class="tipo-<?= $j['tipo'] ?>">
                            <?= strtoupper($j['tipo']) ?>
                        </span>
                    </td>
                    <td><strong><?= $j['numero_bola'] ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    
    <?php endif; ?>
</div>

<!-- 🎉 GRAN CARTEL DE GANADOR -->
<?php if (!empty($avisos)): ?>
<div class="modal-overlay" id="modalAviso">
    <div class="modal-aviso <?= $avisos[0]['tipo'] ?>">
        <?php if ($avisos[0]['tipo'] === 'bingo'): ?>
            <span class="emoji">🎉</span>
            <h2>¡BINGO!</h2>
            <div class="mensaje-principal">
                ¡Cartón lleno!
                <strong>👤 <?= htmlspecialchars($avisos[0]['jugador']) ?></strong>
            </div>
        <?php else: ?>
            <span class="emoji">🏆</span>
            <h2>¡LÍNEA!</h2>
            <div class="mensaje-principal">
                ¡Hizo línea!
                <strong>👤 <?= htmlspecialchars($avisos[0]['jugador']) ?></strong>
            </div>
            <?php if (isset($avisos[0]['fila'])): ?>
            <div class="detalle">📍 Fila #<?= $avisos[0]['fila'] ?> completada</div>
            <?php endif; ?>
        <?php endif; ?>
        
        <div class="detalle">
            🎟️ Cartón #<?= htmlspecialchars($avisos[0]['carton']) ?>
        </div>
        <div class="detalle">
            Con la bola:
            <div class="bola-ganadora"><?= $avisos[0]['bola'] ?></div>
        </div>
        
        <?php if (count($avisos) > 1): ?>
        <div class="detalle" style="margin-top:20px; font-size:18px;">
            Y <?= count($avisos) - 1 ?> ganador(es) más...
        </div>
        <?php endif; ?>
        
        <form method="POST" style="margin:0;">
            <input type="hidden" name="accion" value="cerrar_aviso">
            <button type="submit" class="btn-cerrar">✅ Aceptar</button>
        </form>
    </div>
</div>

<script>
function reproducirSonido(tipo) {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        
        if (tipo === 'bingo') {
            const notas = [523.25, 659.25, 783.99, 1046.50, 1318.51, 1567.98];
            notas.forEach((freq, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = freq;
                osc.type = 'sine';
                gain.gain.setValueAtTime(0.4, ctx.currentTime + i * 0.15);
                gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + i * 0.15 + 0.4);
                osc.start(ctx.currentTime + i * 0.15);
                osc.stop(ctx.currentTime + i * 0.15 + 0.4);
            });
        } else {
            const notas = [440, 554.37, 659.25];
            notas.forEach((freq, i) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.value = freq;
                osc.type = 'sine';
                gain.gain.setValueAtTime(0.3, ctx.currentTime + i * 0.2);
                gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + i * 0.2 + 0.4);
                osc.start(ctx.currentTime + i * 0.2);
                osc.stop(ctx.currentTime + i * 0.2 + 0.4);
            });
        }
    } catch(e) {}
}

reproducirSonido('<?= $avisos[0]['tipo'] ?>');
</script>
<?php endif; ?>

</body>
</html>