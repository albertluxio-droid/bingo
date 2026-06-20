<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    // ELEGIR CARTÓN
    if ($accion === 'elegir') {
        $jugador_id = (int)$_POST['jugador_id'];
        $numero_carton = trim($_POST['numero_carton']);
        
        // Buscar el cartón
        $stmt = $pdo->prepare("SELECT * FROM cartones WHERE numero_carton = ?");
        $stmt->execute([$numero_carton]);
        $carton = $stmt->fetch();
        
        if (!$carton) {
            $_SESSION['error'] = "❌ No existe un cartón con el número '$numero_carton'";
        } elseif ($carton['jugador_id'] !== null) {
            // Ya tiene dueño
            $stmtJ = $pdo->prepare("SELECT nombre FROM jugadores WHERE id = ?");
            $stmtJ->execute([$carton['jugador_id']]);
            $dueno = $stmtJ->fetchColumn();
            $_SESSION['error'] = "❌ El cartón #$numero_carton ya fue elegido por <strong>$dueno</strong>";
        } else {
            // Asignar al jugador
            $pdo->prepare("
                UPDATE cartones 
                SET jugador_id = ?, estado = 'activo', fecha_asignacion = NOW() 
                WHERE id = ?
            ")->execute([$jugador_id, $carton['id']]);
            
            // Obtener nombre del jugador
            $stmtJ = $pdo->prepare("SELECT nombre FROM jugadores WHERE id = ?");
            $stmtJ->execute([$jugador_id]);
            $nombreJugador = $stmtJ->fetchColumn();
            
            $_SESSION['exito'] = "✅ ¡Cartón #$numero_carton asignado a <strong>$nombreJugador</strong>!";
        }
        
        header('Location: elegir_carton.php');
        exit;
    }
    
    // LIBERAR CARTÓN (quitar asignación)
    if ($accion === 'liberar') {
        $carton_id = (int)$_POST['carton_id'];
        $pdo->prepare("
            UPDATE cartones 
            SET jugador_id = NULL, estado = 'disponible', fecha_asignacion = NULL 
            WHERE id = ?
        ")->execute([$carton_id]);
        
        $_SESSION['exito'] = "✅ Cartón liberado y disponible nuevamente";
        
        header('Location: elegir_carton.php');
        exit;
    }
}

$error = $_SESSION['error'] ?? '';
$exito = $_SESSION['exito'] ?? '';
unset($_SESSION['error'], $_SESSION['exito']);

// Jugadores activos
$jugadores = $pdo->query("SELECT * FROM jugadores WHERE activo = 1 ORDER BY nombre")->fetchAll();

// Cartones disponibles
$disponibles = $pdo->query("
    SELECT * FROM cartones 
    WHERE jugador_id IS NULL 
    ORDER BY numero_carton
")->fetchAll();

// Cartones ya asignados
$asignados = $pdo->query("
    SELECT c.*, j.nombre as jugador_nombre
    FROM cartones c
    JOIN jugadores j ON j.id = c.jugador_id
    ORDER BY c.fecha_asignacion DESC, c.numero_carton
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>🎟️ Elegir Cartón</title>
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
    .contenedor { max-width: 1200px; margin: 0 auto; }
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
        padding: 25px;
        border-radius: 15px;
        margin-bottom: 20px;
    }
    
    .mensaje {
        padding: 15px 20px;
        border-radius: 8px;
        margin-bottom: 20px;
        font-weight: bold;
    }
    .mensaje.error { background: #f44336; }
    .mensaje.exito { background: #4caf50; }
    
    .form-elegir {
        background: linear-gradient(135deg, #ff9800, #f57c00);
        padding: 30px;
        border-radius: 15px;
        margin-bottom: 25px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    }
    .form-elegir h2 {
        margin: 0 0 20px 0;
        text-align: center;
        font-size: 28px;
    }
    .form-elegir .campos {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 15px;
        align-items: end;
    }
    .form-elegir label {
        display: block;
        margin-bottom: 8px;
        font-weight: bold;
    }
    .form-elegir select, .form-elegir input {
        width: 100%;
        padding: 14px;
        border: none;
        border-radius: 8px;
        font-size: 18px;
        font-weight: bold;
    }
    .form-elegir select { color: #333; }
    .form-elegir input {
        text-align: center;
        font-size: 24px;
        letter-spacing: 3px;
    }
    .form-elegir button {
        padding: 14px 30px;
        background: #fff;
        color: #f57c00;
        border: none;
        border-radius: 8px;
        font-size: 18px;
        font-weight: bold;
        cursor: pointer;
        transition: all 0.2s;
        white-space: nowrap;
    }
    .form-elegir button:hover {
        transform: scale(1.05);
        background: #fff9c4;
    }
    
    h3 {
        margin: 0 0 15px 0;
        padding-bottom: 10px;
        border-bottom: 2px solid rgba(255,255,255,0.2);
    }
    
    .cartones-lista {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
        gap: 10px;
        margin-top: 15px;
    }
    .carton-chip {
        background: rgba(255,255,255,0.15);
        padding: 15px;
        border-radius: 10px;
        text-align: center;
        font-weight: bold;
        font-size: 18px;
        cursor: pointer;
        transition: all 0.2s;
        border: 2px solid transparent;
    }
    .carton-chip:hover {
        background: rgba(255,255,255,0.3);
        border-color: #ffeb3b;
        transform: translateY(-3px);
    }
    .carton-chip .num {
        font-size: 24px;
        color: #ffeb3b;
    }
    .carton-chip .tipo {
        font-size: 11px;
        opacity: 0.8;
        margin-top: 3px;
    }
    
    table.asignados {
        width: 100%;
        border-collapse: collapse;
        background: rgba(255,255,255,0.1);
        border-radius: 8px;
        overflow: hidden;
        margin-top: 15px;
    }
    table.asignados th, table.asignados td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    table.asignados th { background: rgba(0,0,0,0.3); }
    
    .btn-liberar {
        background: #ff9800;
        color: white;
        padding: 6px 12px;
        border: none;
        border-radius: 5px;
        cursor: pointer;
        font-weight: bold;
        font-size: 12px;
    }
    .btn-liberar:hover { background: #f57c00; }
    
    .estado-tag {
        display: inline-block;
        padding: 3px 10px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: bold;
    }
    .estado-activo { background: #4caf50; color: white; }
    .estado-linea { background: #ff9800; color: white; }
    .estado-bingo { background: #f44336; color: white; }
    
    .vacio {
        text-align: center;
        padding: 30px;
        opacity: 0.7;
        font-style: italic;
    }
    
    .mini-carton {
        background: white;
        color: black;
        border-radius: 8px;
        padding: 10px;
        margin-top: 10px;
    }
    .mini-carton table {
        width: 100%;
        border-collapse: collapse;
    }
    .mini-carton td {
        border: 1px solid #ccc;
        text-align: center;
        padding: 5px;
        font-size: 14px;
        font-weight: bold;
    }
    .mini-carton td.vacio-celda { background: #f5f5f5; }
</style>
</head>
<body>
<div class="contenedor">
    <h1>🎟️ Elegir Cartón</h1>
    
    <div class="nav">
        <a href="jugadores.php">Jugadores</a>
        <a href="cargar_cartones.php">Cargar Cartones</a>
        <a href="cartones.php">Ver Todos</a>
        <a href="elegir_carton.php" class="activo">🎟️ Elegir Cartón</a>
        <a href="bingo.php">🎱 Jugar</a>
    </div>
    
    <?php if (!empty($error)): ?>
        <div class="mensaje error"><?= $error ?></div>
    <?php endif; ?>
    
    <?php if (!empty($exito)): ?>
        <div class="mensaje exito"><?= $exito ?></div>
    <?php endif; ?>
    
    <?php if (empty($jugadores)): ?>
        <div class="panel" style="text-align:center;">
            <h2>⚠️ No hay jugadores registrados</h2>
            <p>Primero debes registrar jugadores.</p>
            <a href="jugadores.php" style="display:inline-block;padding:12px 25px;background:#4caf50;color:white;text-decoration:none;border-radius:8px;font-weight:bold;">
                Ir a Jugadores →
            </a>
        </div>
    <?php else: ?>
    
    <!-- FORMULARIO PRINCIPAL: ELEGIR CARTÓN -->
    <div class="form-elegir">
        <h2>🎟️ Asignar Cartón a Jugador</h2>
        
        <?php if (empty($disponibles)): ?>
            <div style="text-align:center; background:rgba(0,0,0,0.2); padding:20px; border-radius:10px;">
                <h3 style="border:none; padding:0; margin:0;">⚠️ No hay cartones disponibles</h3>
                <p>Primero carga cartones en <a href="cargar_cartones.php" style="color:#ffeb3b;">Cargar Cartones</a></p>
            </div>
        <?php else: ?>
        <form method="POST">
            <input type="hidden" name="accion" value="elegir">
            
            <div class="campos">
                <div>
                    <label>👤 Jugador:</label>
                    <select name="jugador_id" required>
                        <option value="">-- Selecciona --</option>
                        <?php foreach ($jugadores as $j): ?>
                            <option value="<?= $j['id'] ?>"><?= htmlspecialchars($j['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div>
                    <label>🎟️ Número de Cartón:</label>
                    <input type="text" name="numero_carton" 
                           placeholder="Ej: 001" required
                           list="cartones-disponibles"
                           autocomplete="off">
                    <datalist id="cartones-disponibles">
                        <?php foreach ($disponibles as $d): ?>
                            <option value="<?= htmlspecialchars($d['numero_carton']) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                
                <div>
                    <button type="submit">✅ Asignar</button>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </div>
    
    <!-- CARTONES DISPONIBLES -->
    <div class="panel">
        <h3>📋 Cartones Disponibles (<?= count($disponibles) ?>)</h3>
        <?php if (empty($disponibles)): ?>
            <div class="vacio">No hay cartones disponibles para asignar</div>
        <?php else: ?>
            <div class="cartones-lista">
                <?php foreach ($disponibles as $d): ?>
                <div class="carton-chip" onclick="seleccionarCarton('<?= htmlspecialchars($d['numero_carton']) ?>')">
                    <div class="num">#<?= htmlspecialchars($d['numero_carton']) ?></div>
                    <div class="tipo"><?= $d['tipo'] === 'manual' ? '✍️' : '🎲' ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- CARTONES YA ASIGNADOS -->
    <div class="panel">
        <h3>✅ Cartones Asignados (<?= count($asignados) ?>)</h3>
        <?php if (empty($asignados)): ?>
            <div class="vacio">Ningún cartón ha sido asignado aún</div>
        <?php else: ?>
        <table class="asignados">
            <thead>
                <tr>
                    <th>N° Cartón</th>
                    <th>Jugador</th>
                    <th>Tipo</th>
                    <th>Estado</th>
                    <th>Asignado</th>
                    <th>Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($asignados as $a): 
                    $estadoClase = 'estado-activo'; $estadoTexto = 'Activo';
                    if ($a['estado'] === 'ganador_linea') { $estadoClase = 'estado-linea'; $estadoTexto = '🏆 LÍNEA'; }
                    if ($a['estado'] === 'ganador_bingo') { $estadoClase = 'estado-bingo'; $estadoTexto = '🎉 BINGO!'; }
                ?>
                <tr>
                    <td><strong>#<?= htmlspecialchars($a['numero_carton']) ?></strong></td>
                    <td>👤 <?= htmlspecialchars($a['jugador_nombre']) ?></td>
                    <td><?= $a['tipo'] === 'manual' ? '✍️ Manual' : '🎲 Auto' ?></td>
                    <td><span class="estado-tag <?= $estadoClase ?>"><?= $estadoTexto ?></span></td>
                    <td><?= $a['fecha_asignacion'] ? date('d/m H:i', strtotime($a['fecha_asignacion'])) : '-' ?></td>
                    <td>
                        <form method="POST" style="display:inline;" 
                              onsubmit="return confirm('¿Liberar este cartón? Quedará disponible nuevamente.')">
                            <input type="hidden" name="accion" value="liberar">
                            <input type="hidden" name="carton_id" value="<?= $a['id'] ?>">
                            <button type="submit" class="btn-liberar">🔓 Liberar</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    
    <?php endif; ?>
</div>

<script>
function seleccionarCarton(numero) {
    const input = document.querySelector('input[name="numero_carton"]');
    if (input) {
        input.value = numero;
        input.focus();
        // Scroll al formulario
        document.querySelector('.form-elegir').scrollIntoView({ behavior: 'smooth' });
    }
}
</script>
</body>
</html>