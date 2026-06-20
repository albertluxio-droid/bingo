<?php
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    // CARGA MANUAL (sin asignar a jugador)
    if ($accion === 'cargar_manual') {
        $numero_carton = trim($_POST['numero_carton']);
        
        $numeros = [];
        for ($fila = 0; $fila < 3; $fila++) {
            $numeros[$fila] = [];
            for ($col = 0; $col < 5; $col++) {
                $campo = "num_{$fila}_{$col}";
                $numeros[$fila][$col] = $_POST[$campo] ?? '';
            }
        }
        
        $errores = validarCartonManual($numeros);
        
        if (empty($errores)) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM cartones WHERE numero_carton = ?");
            $stmt->execute([$numero_carton]);
            
            if ($stmt->fetchColumn() > 0) {
                $_SESSION['error'] = "⚠️ El número de cartón '$numero_carton' ya existe";
            } else {
                $carton3x9 = convertirACarton3x9($numeros);
                
                $stmt = $pdo->prepare("
                    INSERT INTO cartones (numero_carton, jugador_id, datos_json, tipo, estado) 
                    VALUES (?, NULL, ?, 'manual', 'disponible')
                ");
                $stmt->execute([$numero_carton, json_encode($carton3x9)]);
                
                $_SESSION['exito'] = "✅ Cartón #$numero_carton cargado (disponible para asignar)";
            }
        } else {
            $_SESSION['error'] = implode('<br>', $errores);
        }
        
        header('Location: cargar_cartones.php');
        exit;
    }
    
    // GENERAR AUTOMÁTICO (sin asignar)
    if ($accion === 'generar_auto') {
        $numero_carton = trim($_POST['numero_carton']);
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM cartones WHERE numero_carton = ?");
        $stmt->execute([$numero_carton]);
        
        if ($stmt->fetchColumn() > 0) {
            $_SESSION['error'] = "⚠️ El número de cartón '$numero_carton' ya existe";
        } else {
            $carton = generarCarton();
            $stmt = $pdo->prepare("
                INSERT INTO cartones (numero_carton, jugador_id, datos_json, tipo, estado) 
                VALUES (?, NULL, ?, 'automatico', 'disponible')
            ");
            $stmt->execute([$numero_carton, json_encode($carton)]);
            
            $_SESSION['exito'] = "✅ Cartón #$numero_carton generado (disponible)";
        }
        
        header('Location: cargar_cartones.php');
        exit;
    }
    
    // CARGAR VARIOS DE UNA VEZ
    if ($accion === 'cargar_varios') {
        $desde = (int)$_POST['desde'];
        $hasta = (int)$_POST['hasta'];
        $cantidad = 0;
        $errores = [];
        
        for ($n = $desde; $n <= $hasta; $n++) {
            $num_carton = str_pad($n, 3, '0', STR_PAD_LEFT);
            
            // Verificar si ya existe
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM cartones WHERE numero_carton = ?");
            $stmt->execute([$num_carton]);
            
            if ($stmt->fetchColumn() === 0) {
                $carton = generarCarton();
                $stmt = $pdo->prepare("
                    INSERT INTO cartones (numero_carton, jugador_id, datos_json, tipo, estado) 
                    VALUES (?, NULL, ?, 'automatico', 'disponible')
                ");
                $stmt->execute([$num_carton, json_encode($carton)]);
                $cantidad++;
            } else {
                $errores[] = $num_carton;
            }
        }
        
        $_SESSION['exito'] = "✅ Se cargaron $cantidad cartones (del $desde al $hasta)";
        if (!empty($errores)) {
            $_SESSION['error'] = "⚠️ Ya existían: " . implode(', ', $errores);
        }
        
        header('Location: cargar_cartones.php');
        exit;
    }
}

$error = $_SESSION['error'] ?? '';
$exito = $_SESSION['exito'] ?? '';
unset($_SESSION['error'], $_SESSION['exito']);

// Estadísticas
$totalCartones = $pdo->query("SELECT COUNT(*) FROM cartones")->fetchColumn();
$disponibles = $pdo->query("SELECT COUNT(*) FROM cartones WHERE estado = 'disponible'")->fetchColumn();
$asignados = $pdo->query("SELECT COUNT(*) FROM cartones WHERE jugador_id IS NOT NULL")->fetchColumn();

// Siguiente número sugerido
$ultimoCarton = $pdo->query("SELECT numero_carton FROM cartones ORDER BY id DESC LIMIT 1")->fetchColumn();
$siguienteNumero = $ultimoCarton ? str_pad((int)$ultimoCarton + 1, 3, '0', STR_PAD_LEFT) : '001';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>📄 Cargar Cartones (Admin)</title>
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
    .contenedor { max-width: 1100px; margin: 0 auto; }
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
    
    .stats {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 15px;
        margin-bottom: 20px;
    }
    .stat-card {
        background: rgba(0,0,0,0.3);
        padding: 20px;
        border-radius: 10px;
        text-align: center;
    }
    .stat-card .numero {
        font-size: 42px;
        font-weight: bold;
        color: #ffeb3b;
    }
    .stat-card .label {
        font-size: 14px;
        opacity: 0.9;
        margin-top: 5px;
    }
    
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
    
    .tabs {
        display: flex;
        gap: 10px;
        margin-bottom: 20px;
    }
    .tab {
        flex: 1;
        padding: 15px;
        background: rgba(255,255,255,0.1);
        border: 2px solid rgba(255,255,255,0.2);
        border-radius: 10px;
        cursor: pointer;
        text-align: center;
        font-weight: bold;
        transition: all 0.3s;
    }
    .tab:hover { background: rgba(255,255,255,0.2); }
    .tab.active {
        background: rgba(255,255,255,0.3);
        border-color: #ffeb3b;
    }
    
    .tab-content { display: none; }
    .tab-content.active { display: block; }
    
    .form-group {
        margin-bottom: 20px;
    }
    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: bold;
        font-size: 16px;
    }
    .form-group input {
        width: 100%;
        padding: 12px;
        border: 2px solid rgba(255,255,255,0.3);
        border-radius: 8px;
        background: rgba(255,255,255,0.1);
        color: white;
        font-size: 16px;
    }
    .form-group input:focus {
        outline: none;
        border-color: #ffeb3b;
    }
    .form-group input::placeholder { color: rgba(255,255,255,0.5); }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
    }
    
    .tabla-carton {
        background: white;
        border-radius: 10px;
        padding: 20px;
        margin: 20px 0;
    }
    .tabla-carton table {
        width: 100%;
        border-collapse: collapse;
    }
    .tabla-carton th {
        background: #1e3c72;
        color: white;
        padding: 10px;
        text-align: center;
    }
    .tabla-carton td {
        padding: 8px;
        text-align: center;
    }
    .tabla-carton input[type="number"] {
        width: 70px;
        padding: 10px;
        border: 2px solid #ccc;
        border-radius: 5px;
        text-align: center;
        font-size: 18px;
        font-weight: bold;
    }
    .tabla-carton input[type="number"]:focus {
        outline: none;
        border-color: #2196f3;
        background: #e3f2fd;
    }
    
    button {
        padding: 12px 30px;
        font-size: 16px;
        font-weight: bold;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s;
    }
    button:hover { transform: translateY(-2px); }
    .btn-primary { background: #4caf50; color: white; }
    .btn-secondary { background: #2196f3; color: white; }
    .btn-warning { background: #ff9800; color: white; }
    
    .info-box {
        background: rgba(255,235,59,0.2);
        border-left: 4px solid #ffeb3b;
        padding: 15px;
        border-radius: 5px;
        margin: 20px 0;
    }
    .info-box h4 {
        margin: 0 0 10px 0;
        color: #ffeb3b;
    }
    .info-box ul {
        margin: 0;
        padding-left: 20px;
    }
    .info-box li { margin: 5px 0; }
</style>
</head>
<body>
<div class="contenedor">
    <h1>📄 Cargar Cartones (Admin)</h1>
    
    <div class="nav">
        <a href="jugadores.php">Jugadores</a>
        <a href="cargar_cartones.php" class="activo">Cargar Cartones</a>
        <a href="cartones.php">Ver Cartones</a>
        <a href="elegir_carton.php">🎟️ Elegir Cartón</a>
        <a href="bingo.php">🎱 Jugar</a>
    </div>
    
    <!-- ESTADÍSTICAS -->
    <div class="stats">
        <div class="stat-card">
            <div class="numero"><?= $totalCartones ?></div>
            <div class="label">Total de cartones</div>
        </div>
        <div class="stat-card">
            <div class="numero"><?= $disponibles ?></div>
            <div class="label">Disponibles</div>
        </div>
        <div class="stat-card">
            <div class="numero"><?= $asignados ?></div>
            <div class="label">Asignados</div>
        </div>
    </div>
    
    <?php if (!empty($error)): ?>
        <div class="mensaje error"><?= $error ?></div>
    <?php endif; ?>
    
    <?php if (!empty($exito)): ?>
        <div class="mensaje exito"><?= $exito ?></div>
    <?php endif; ?>
    
    <!-- TABS -->
    <div class="tabs">
        <div class="tab active" onclick="cambiarTab('manual', this)">✍️ Carga Manual</div>
        <div class="tab" onclick="cambiarTab('auto', this)">🎲 Generar Uno</div>
        <div class="tab" onclick="cambiarTab('varios', this)">📦 Generar Varios</div>
    </div>
    
    <!-- CARGA MANUAL -->
    <div id="tab-manual" class="tab-content active">
        <div class="panel">
            <h2>✍️ Cargar Cartón Manualmente</h2>
            
            <div class="info-box">
                <h4>📋 Instrucciones:</h4>
                <ul>
                    <li>Ingresa el <strong>número único</strong> del cartón (ej: 001, A-001)</li>
                    <li>El cartón quedará <strong>disponible</strong> para que un jugador lo elija</li>
                    <li>Ingresa los <strong>15 números</strong> del cartón (5 por fila)</li>
                    <li>Números entre <strong>1 y 90</strong> sin repetir</li>
                </ul>
            </div>
            
            <form method="POST">
                <input type="hidden" name="accion" value="cargar_manual">
                
                <div class="form-group">
                    <label>Número de Cartón:</label>
                    <input type="text" name="numero_carton" value="<?= $siguienteNumero ?>" 
                           placeholder="Ej: 001, A-001" required>
                </div>
                
                <div class="tabla-carton">
                    <table>
                        <thead>
                            <tr>
                                <th>Fila</th>
                                <th>Número 1</th>
                                <th>Número 2</th>
                                <th>Número 3</th>
                                <th>Número 4</th>
                                <th>Número 5</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php for ($fila = 0; $fila < 3; $fila++): ?>
                            <tr>
                                <td><strong>Fila <?= $fila + 1 ?></strong></td>
                                <?php for ($col = 0; $col < 5; $col++): ?>
                                <td>
                                    <input type="number" name="num_<?= $fila ?>_<?= $col ?>" 
                                           min="1" max="90" required>
                                </td>
                                <?php endfor; ?>
                            </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
                
                <button type="submit" class="btn-primary">💾 Guardar Cartón</button>
            </form>
        </div>
    </div>
    
    <!-- GENERAR UNO -->
    <div id="tab-auto" class="tab-content">
        <div class="panel">
            <h2>🎲 Generar un Cartón Automáticamente</h2>
            
            <form method="POST">
                <input type="hidden" name="accion" value="generar_auto">
                
                <div class="form-group">
                    <label>Número de Cartón:</label>
                    <input type="text" name="numero_carton" value="<?= $siguienteNumero ?>" 
                           placeholder="Ej: 001, A-001" required>
                </div>
                
                <div class="info-box">
                    <h4>ℹ️ Generación automática:</h4>
                    <ul>
                        <li>El sistema generará un cartón válido aleatoriamente</li>
                        <li>Quedará disponible para que un jugador lo elija</li>
                    </ul>
                </div>
                
                <button type="submit" class="btn-secondary">🎲 Generar Cartón</button>
            </form>
        </div>
    </div>
    
    <!-- GENERAR VARIOS -->
    <div id="tab-varios" class="tab-content">
        <div class="panel">
            <h2>📦 Generar Varios Cartones de una Vez</h2>
            
            <form method="POST">
                <input type="hidden" name="accion" value="cargar_varios">
                
                <div class="info-box">
                    <h4>ℹ️ Carga masiva:</h4>
                    <ul>
                        <li>Genera cartones automáticos desde un número hasta otro</li>
                        <li>Los números se formatean con 3 dígitos (001, 002, 003...)</li>
                        <li>Si un número ya existe, se salta automáticamente</li>
                    </ul>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Desde número:</label>
                        <input type="number" name="desde" value="1" min="1" required>
                    </div>
                    <div class="form-group">
                        <label>Hasta número:</label>
                        <input type="number" name="hasta" value="50" min="1" required>
                    </div>
                </div>
                
                <button type="submit" class="btn-warning">📦 Generar Cartones</button>
            </form>
        </div>
    </div>
</div>

<script>
function cambiarTab(tab, el) {
    document.querySelectorAll('.tab-content').forEach(e => e.classList.remove('active'));
    document.querySelectorAll('.tab').forEach(e => e.classList.remove('active'));
    document.getElementById('tab-' + tab).classList.add('active');
    el.classList.add('active');
}
</script>
</body>
</html>