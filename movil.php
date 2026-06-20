<?php
session_start();
require_once 'config.php';

// ============================================
// INICIALIZAR JUGADOR
// ============================================
$mensaje = '';
$error = '';
$jugador = null;
$carton = null;

// Si viene un ID de jugador en la sesión, cargarlo
if (isset($_SESSION['jugador_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM " . TABLA_JUGADORES . " WHERE id = ?");
    $stmt->execute([$_SESSION['jugador_id']]);
    $jugador = $stmt->fetch();
    
    if ($jugador) {
        // Cargar cartón del jugador
        $stmt = $pdo->prepare("SELECT * FROM " . TABLA_CARTONES . " WHERE jugador_id = ?");
        $stmt->execute([$jugador['id']]);
        $cartonData = $stmt->fetch();
        
        if ($cartonData) {
            $carton = json_decode($cartonData['numeros_carton'], true);
        }
    }
}

// ============================================
// PROCESAR REGISTRO
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    
    if (empty($nombre)) {
        $error = 'Por favor ingresa tu nombre';
    } else {
        // Verificar si ya existe un jugador con ese nombre
        $stmt = $pdo->prepare("SELECT * FROM " . TABLA_JUGADORES . " WHERE nombre = ?");
        $stmt->execute([$nombre]);
        $jugadorExistente = $stmt->fetch();
        
        if ($jugadorExistente) {
            // Reutilizar jugador existente
            $_SESSION['jugador_id'] = $jugadorExistente['id'];
            header('Location: movil.php');
            exit;
        } else {
            // Crear nuevo jugador
            $stmt = $pdo->prepare("INSERT INTO " . TABLA_JUGADORES . " (nombre, fecha_registro) VALUES (?, NOW())");
            $stmt->execute([$nombre]);
            $_SESSION['jugador_id'] = $pdo->lastInsertId();
            
            // Generar cartón automático para el jugador
            require_once 'config.php';
            $nuevoCarton = generarCarton();
            
            $stmt = $pdo->prepare("INSERT INTO " . TABLA_CARTONES . " (jugador_id, numeros_carton, estado) VALUES (?, ?, 'activo')");
            $stmt->execute([$_SESSION['jugador_id'], json_encode($nuevoCarton)]);
            
            header('Location: movil.php');
            exit;
        }
    }
}

// ============================================
// OBTENER BOLAS SACADAS DEL JUEGO ACTUAL
// ============================================
$stmt = $pdo->query("SELECT bolas_sacadas FROM bingo_juego_actual WHERE id = 1");
$juego = $stmt->fetch();
$bolasSacadas = [];
if ($juego) {
    $bolasSacadas = json_decode($juego['bolas_sacadas'], true) ?? [];
}

// ============================================
// MARCAR NÚMERO (AJAX)
// ============================================
if (isset($_POST['marcar_numero']) && $jugador && $carton) {
    $numero = (int)$_POST['marcar_numero'];
    
    // Verificar que el número está en el cartón
    $encontrado = false;
    foreach ($carton as $fila) {
        if (in_array($numero, $fila)) {
            $encontrado = true;
            break;
        }
    }
    
    if ($encontrado && in_array($numero, $bolasSacadas)) {
        // Obtener marcados actuales
        $marcados = json_decode($jugador['numeros_marcados'], true) ?? [];
        
        // Toggle: marcar o desmarcar
        if (in_array($numero, $marcados)) {
            $marcados = array_diff($marcados, [$numero]);
        } else {
            $marcados[] = $numero;
        }
        $marcados = array_values($marcados);
        
        // Actualizar en BD
        $stmt = $pdo->prepare("UPDATE " . TABLA_JUGADORES . " SET numeros_marcados = ? WHERE id = ?");
        $stmt->execute([json_encode($marcados), $jugador['id']]);
        
        // Recargar datos
        $stmt = $pdo->prepare("SELECT * FROM " . TABLA_JUGADORES . " WHERE id = ?");
        $stmt->execute([$jugador['id']]);
        $jugador = $stmt->fetch();
        
        echo json_encode(['success' => true, 'marcados' => $marcados]);
        exit;
    }
    
    echo json_encode(['success' => false, 'error' => 'Número no válido']);
    exit;
}

// ============================================
// VERIFICAR ESTADO (AJAX POLLING)
// ============================================
if (isset($_GET['actualizar'])) {
    // Recargar bolas sacadas
    $stmt = $pdo->query("SELECT bolas_sacadas FROM bingo_juego_actual WHERE id = 1");
    $juego = $stmt->fetch();
    $bolasSacadas = json_decode($juego['bolas_sacadas'], true) ?? [];
    
    // Recargar jugador
    if ($jugador) {
        $stmt = $pdo->prepare("SELECT * FROM " . TABLA_JUGADORES . " WHERE id = ?");
        $stmt->execute([$jugador['id']]);
        $jugador = $stmt->fetch();
    }
    
    echo json_encode([
        'bolas_sacadas' => $bolasSacadas,
        'marcados' => json_decode($jugador['numeros_marcados'], true) ?? []
    ]);
    exit;
}

$marcados = $jugador ? (json_decode($jugador['numeros_marcados'], true) ?? []) : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>🎱 Mi Cartón - Bingo</title>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: 'Segoe UI', Arial, sans-serif;
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: #fff;
        margin: 0;
        padding: 15px;
        min-height: 100vh;
    }
    h1 { text-align: center; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); margin-bottom: 10px; }
    
    .login-form {
        max-width: 400px;
        margin: 50px auto;
        background: rgba(255,255,255,0.95);
        padding: 30px;
        border-radius: 15px;
        color: #000;
    }
    .login-form input[type="text"] {
        width: 100%;
        padding: 15px;
        font-size: 16px;
        border: 2px solid #ddd;
        border-radius: 8px;
        margin-bottom: 15px;
    }
    .login-form button {
        width: 100%;
        padding: 15px;
        font-size: 18px;
        font-weight: bold;
        background: #667eea;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
    }
    .login-form button:hover { background: #5568d3; }
    
    .error {
        background: #f44336;
        color: white;
        padding: 10px;
        border-radius: 8px;
        margin-bottom: 15px;
        text-align: center;
    }
    
    .info-jugador {
        text-align: center;
        padding: 15px;
        background: rgba(255,255,255,0.2);
        border-radius: 10px;
        margin-bottom: 20px;
    }
    .info-jugador h2 { margin: 0 0 10px 0; }
    
    .bola-actual-display {
        display: inline-block;
        width: 80px;
        height: 80px;
        line-height: 80px;
        border-radius: 50%;
        background: radial-gradient(circle at 30% 30%, #ffeb3b, #f57c00);
        color: #000;
        font-size: 32px;
        font-weight: bold;
        box-shadow: 0 0 20px rgba(255,235,59,0.8);
        margin: 10px;
        animation: pulse 1s infinite alternate;
    }
    @keyframes pulse {
        from { transform: scale(1); }
        to { transform: scale(1.05); }
    }
    
    .carton-container {
        max-width: 500px;
        margin: 0 auto;
        background: #fff;
        color: #000;
        border-radius: 15px;
        padding: 15px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    }
    .carton-container h3 {
        text-align: center;
        color: #667eea;
        margin: 0 0 15px 0;
    }
    table {
        width: 100%;
        border-collapse: collapse;
    }
    td {
        border: 2px solid #ccc;
        text-align: center;
        padding: 12px 5px;
        font-size: 18px;
        font-weight: bold;
        width: 11%;
        cursor: pointer;
        transition: all 0.2s;
        user-select: none;
    }
    td.vacio {
        background: #f5f5f5;
        cursor: default;
        border-color: #e0e0e0;
    }
    td.marcable:hover {
        background: #fff9c4;
        transform: scale(1.05);
    }
    td.marcado {
        background: #ff5722 !important;
        color: white !important;
        animation: markAnim 0.3s ease;
    }
    @keyframes markAnim {
        0% { transform: scale(1); }
        50% { transform: scale(1.15); }
        100% { transform: scale(1); }
    }
    td.sacada {
        background: #c8e6c9;
    }
    
    .contador {
        text-align: center;
        margin-top: 15px;
        font-size: 16px;
        background: rgba(255,255,255,0.2);
        padding: 10px;
        border-radius: 8px;
    }
    
    .ultima-bola {
        text-align: center;
        margin-bottom: 15px;
    }
    
    .loading {
        text-align: center;
        padding: 20px;
        font-size: 18px;
    }
    
    /* Responsive */
    @media (max-width: 480px) {
        td {
            padding: 8px 2px;
            font-size: 14px;
        }
        .bola-actual-display {
            width: 60px;
            height: 60px;
            line-height: 60px;
            font-size: 24px;
        }
    }
</style>
</head>
<body>

<?php if (!$jugador): ?>
    <!-- FORMULARIO DE REGISTRO -->
    <div class="login-form">
        <h1 style="color: #667eea;">🎱 Bingo en Vivo</h1>
        <p style="text-align: center; color: #666; margin-bottom: 20px;">
            Ingresa tu nombre para recibir tu cartón
        </p>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <input type="text" name="nombre" placeholder="Tu nombre" required autofocus>
            <button type="submit">🎮 Comenzar a Jugar</button>
        </form>
    </div>

<?php else: ?>
    <!-- VISTA DEL JUEGO -->
    <div class="info-jugador">
        <h2>¡Hola, <?= htmlspecialchars($jugador['nombre']) ?>!</h2>
        <div class="ultima-bola">
            <span>Última bola:</span><br>
            <?php if (!empty($bolasSacadas)): ?>
                <div class="bola-actual-display"><?= end($bolasSacadas) ?></div>
            <?php else: ?>
                <div class="bola-actual-display" style="background: #555; color: #999; animation: none;">?</div>
            <?php endif; ?>
        </div>
        <div style="font-size: 14px; opacity: 0.9;">
            Bolas sacadas: <?= count($bolasSacadas) ?> / 90
        </div>
    </div>
    
    <?php if ($carton): ?>
        <div class="carton-container">
            <h3>📄 Tu Cartón</h3>
            <table>
                <?php for ($fila = 0; $fila < 3; $fila++): ?>
                    <tr>
                        <?php for ($col = 0; $col < 9; $col++): 
                            $num = $carton[$fila][$col] ?? null;
                            if ($num === null): ?>
                                <td class="vacio"></td>
                            <?php else: 
                                $esMarcado = in_array($num, $marcados);
                                $esSacada = in_array($num, $bolasSacadas);
                                $clase = '';
                                if ($esMarcado) $clase = 'marcado';
                                elseif ($esSacada) $clase = 'sacada marcable';
                                else $clase = 'marcable';
                            ?>
                                <td class="<?= $clase ?>" data-numero="<?= $num ?>" onclick="marcarNumero(<?= $num ?>)">
                                    <?= $num ?>
                                </td>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </tr>
                <?php endfor; ?>
            </table>
        </div>
        
        <div class="contador">
            <strong>Números marcados:</strong> <?= count($marcados) ?> / 15
            <br><small>Toca los números que salieron para marcarlos</small>
        </div>
    <?php else: ?>
        <div class="loading">
            ⏳ Generando tu cartón...
        </div>
    <?php endif; ?>

<?php endif; ?>

<script>
<?php if ($jugador && $carton): ?>
let ultimoCheck = Date.now();

function marcarNumero(num) {
    // Solo permitir marcar si el número ya salió
    fetch('movil.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'marcar_numero=' + num
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            location.reload();
        } else {
            alert('Solo puedes marcar números que ya fueron sorteados');
        }
    })
    .catch(error => console.error('Error:', error));
}

// Auto-refresh cada 3 segundos para actualizar bolas
setInterval(() => {
    fetch('movil.php?actualizar=1')
        .then(response => response.json())
        .then(data => {
            // Actualizar última bola
            const bolas = data.bolas_sacadas;
            if (bolas.length > 0) {
                const ultimaBolaEl = document.querySelector('.bola-actual-display');
                if (ultimaBolaEl && ultimaBolaEl.textContent != bolas[bolas.length - 1]) {
                    // Flash effect
                    ultimaBolaEl.style.animation = 'none';
                    setTimeout(() => {
                        ultimaBolaEl.textContent = bolas[bolas.length - 1];
                        ultimaBolaEl.style.animation = 'pulse 1s infinite alternate';
                    }, 100);
                }
            }
            
            // Actualizar contador de bolas sacadas
            const contadorEl = document.querySelector('.contador');
            if (contadorEl) {
                const currentText = contadorEl.innerHTML;
                const newText = currentText.replace(/Bolas sacadas: \d+/, 'Bolas sacadas: ' + bolas.length);
                // No actualizamos todo el HTML para no perder el conteo de marcados
            }
        })
        .catch(error => console.error('Error al actualizar:', error));
}, 3000);
<?php endif; ?>
</script>

</body>
</html>
