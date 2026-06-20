<?php
session_start();
require_once 'config.php';

// Obtener ID del cartón
$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: cartones.php');
    exit;
}

// Obtener datos del cartón
$stmt = $pdo->prepare("
    SELECT c.*, j.nombre as jugador_nombre
    FROM cartones c
    LEFT JOIN jugadores j ON j.id = c.jugador_id
    WHERE c.id = ?
");
$stmt->execute([$id]);
$carton = $stmt->fetch();

if (!$carton) {
    $_SESSION['error'] = "❌ Cartón no encontrado";
    header('Location: cartones.php');
    exit;
}

// Obtener todos los jugadores
$jugadores = $pdo->query("SELECT * FROM jugadores WHERE activo = 1 ORDER BY nombre")->fetchAll();

// Procesar actualización
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    if ($accion === 'actualizar') {
        $numero_carton = trim($_POST['numero_carton']);
        $jugador_id = !empty($_POST['jugador_id']) ? (int)$_POST['jugador_id'] : null;
        
        // Recoger números
        $numeros = [];
        for ($fila = 0; $fila < 3; $fila++) {
            $numeros[$fila] = [];
            for ($col = 0; $col < 5; $col++) {
                $campo = "num_{$fila}_{$col}";
                $numeros[$fila][$col] = $_POST[$campo] ?? '';
            }
        }
        
        // Validar
        $errores = validarCartonManual($numeros);
        
        // Verificar que el número de cartón no exista en OTRO cartón
        $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM cartones WHERE numero_carton = ? AND id != ?");
        $stmtCheck->execute([$numero_carton, $id]);
        
        if ($stmtCheck->fetchColumn() > 0) {
            $errores[] = "⚠️ El número de cartón '$numero_carton' ya existe en otro cartón";
        }
        
        if (empty($errores)) {
            // Convertir a estructura 3x9
            $carton3x9 = convertirACarton3x9($numeros);
            
            // Determinar nuevo estado
            $nuevoEstado = 'disponible';
            if ($jugador_id !== null) {
                $nuevoEstado = 'activo';
            }
            
            // Actualizar en BD
            $stmt = $pdo->prepare("
                UPDATE cartones 
                SET numero_carton = ?, 
                    jugador_id = ?, 
                    datos_json = ?, 
                    estado = ?,
                    fecha_asignacion = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $numero_carton,
                $jugador_id,
                json_encode($carton3x9),
                $nuevoEstado,
                $jugador_id !== null ? date('Y-m-d H:i:s') : null,
                $id
            ]);
            
            $_SESSION['exito'] = "✅ Cartón #$numero_carton actualizado exitosamente";
            header('Location: cartones.php');
            exit;
        } else {
            $_SESSION['error'] = implode('<br>', $errores);
        }
    }
}

$error = $_SESSION['error'] ?? '';
unset($_SESSION['error']);

// ============================================
// ⭐ FUNCIÓN CORREGIDA: Extraer números del cartón 3x9
// ============================================
function extraerNumerosDelCarton($datos) {
    $numerosActuales = [];
    
    for ($fila = 0; $fila < 3; $fila++) {
        // Inicializar fila con 5 espacios vacíos
        $numerosActuales[$fila] = ['', '', '', '', ''];
        $idx = 0;
        
        // Recorrer las 9 columnas
        for ($col = 0; $col < 9; $col++) {
            // Verificar si existe el valor y no es null/vacío
            if (isset($datos[$fila][$col]) && $datos[$fila][$col] !== null && $datos[$fila][$col] !== '') {
                $num = (int)$datos[$fila][$col];
                // Solo agregar si es un número válido (1-90)
                if ($num >= 1 && $num <= 90 && $idx < 5) {
                    $numerosActuales[$fila][$idx] = $num;
                    $idx++;
                }
            }
        }
    }
    
    return $numerosActuales;
}

// Extraer números actuales del cartón
$datos = json_decode($carton['datos_json'], true);
$numerosActuales = extraerNumerosDelCarton($datos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>✏️ Editar Cartón #<?= htmlspecialchars($carton['numero_carton']) ?></title>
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
    .nav a:hover { background: rgba(255,255,255,0.3); }
    
    .panel {
        background: rgba(0,0,0,0.3);
        padding: 30px;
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
    
    .form-group {
        margin-bottom: 25px;
    }
    .form-group label {
        display: block;
        margin-bottom: 10px;
        font-weight: bold;
        font-size: 18px;
    }
    .form-group input, .form-group select {
        width: 100%;
        padding: 14px;
        border: 2px solid rgba(255,255,255,0.3);
        border-radius: 8px;
        background: rgba(255,255,255,0.1);
        color: white;
        font-size: 16px;
    }
    .form-group input:focus, .form-group select:focus {
        outline: none;
        border-color: #ffeb3b;
        background: rgba(255,255,255,0.15);
    }
    .form-group input::placeholder { color: rgba(255,255,255,0.5); }
    .form-group select option { background: #1e3c72; color: white; }
    
    .tabla-carton {
        background: white;
        border-radius: 10px;
        padding: 25px;
        margin: 25px 0;
    }
    .tabla-carton h3 {
        margin: 0 0 20px 0;
        color: #1e3c72;
        text-align: center;
    }
    .tabla-carton table {
        width: 100%;
        border-collapse: collapse;
    }
    .tabla-carton th {
        background: #1e3c72;
        color: white;
        padding: 12px;
        text-align: center;
    }
    .tabla-carton td {
        padding: 10px;
        text-align: center;
    }
    .tabla-carton input[type="number"] {
        width: 80px;
        padding: 12px;
        border: 2px solid #ccc;
        border-radius: 5px;
        text-align: center;
        font-size: 20px;
        font-weight: bold;
    }
    .tabla-carton input[type="number"]:focus {
        outline: none;
        border-color: #2196f3;
        background: #e3f2fd;
    }
    
    .botones {
        text-align: center;
        margin-top: 30px;
    }
    button, .btn {
        padding: 15px 40px;
        font-size: 18px;
        font-weight: bold;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s;
        margin: 5px;
        text-decoration: none;
        display: inline-block;
    }
    button:hover, .btn:hover { transform: translateY(-2px); }
    .btn-primary { background: #4caf50; color: white; }
    .btn-secondary { background: #607d8b; color: white; }
    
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
    
    .carton-info {
        background: rgba(255,255,255,0.1);
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        display: flex;
        justify-content: space-around;
        flex-wrap: wrap;
        gap: 15px;
    }
    .carton-info .dato {
        text-align: center;
    }
    .carton-info .dato .label {
        font-size: 12px;
        opacity: 0.8;
    }
    .carton-info .dato .valor {
        font-size: 20px;
        font-weight: bold;
        color: #ffeb3b;
    }
    
    .preview-carton {
        background: white;
        color: black;
        border-radius: 10px;
        padding: 15px;
        margin-top: 20px;
    }
    .preview-carton h4 {
        margin: 0 0 10px 0;
        color: #1e3c72;
        text-align: center;
    }
    .preview-carton table {
        width: 100%;
        border-collapse: collapse;
    }
    .preview-carton td {
        border: 1px solid #ccc;
        text-align: center;
        padding: 8px;
        font-size: 16px;
        font-weight: bold;
        width: 11%;
    }
    .preview-carton td.vacio-celda { background: #f5f5f5; }
    
    /* Panel de depuración */
    .debug-panel {
        background: rgba(0,0,0,0.5);
        border: 2px dashed #ffeb3b;
        padding: 15px;
        border-radius: 8px;
        margin: 20px 0;
        font-family: 'Courier New', monospace;
        font-size: 12px;
    }
    .debug-panel h4 {
        color: #ffeb3b;
        margin: 0 0 10px 0;
    }
    .debug-panel pre {
        color: #fff;
        margin: 0;
        white-space: pre-wrap;
        word-wrap: break-word;
    }
</style>
</head>
<body>
<div class="contenedor">
    <h1>✏️ Editar Cartón</h1>
    
    <div class="nav">
        <a href="cartones.php">← Volver a Cartones</a>
        <a href="cargar_cartones.php">➕ Cargar Nuevo</a>
        <a href="jugadores.php">👥 Jugadores</a>
    </div>
    
    <?php if (!empty($error)): ?>
        <div class="mensaje error"><?= $error ?></div>
    <?php endif; ?>
    
    <div class="panel">
        <!-- INFO DEL CARTÓN -->
        <div class="carton-info">
            <div class="dato">
                <div class="label">ID Interno</div>
                <div class="valor">#<?= $carton['id'] ?></div>
            </div>
            <div class="dato">
                <div class="label">Tipo</div>
                <div class="valor"><?= $carton['tipo'] === 'manual' ? '✍️ Manual' : '🎲 Auto' ?></div>
            </div>
            <div class="dato">
                <div class="label">Estado Actual</div>
                <div class="valor"><?= ucfirst($carton['estado']) ?></div>
            </div>
            <div class="dato">
                <div class="label">Creado</div>
                <div class="valor"><?= date('d/m/Y', strtotime($carton['fecha_creacion'])) ?></div>
            </div>
        </div>
        
        <!-- VISTA PREVIA DEL CARTÓN ACTUAL -->
        <div class="preview-carton">
            <h4>👁️ Vista previa del cartón actual</h4>
            <table>
                <?php for ($fila = 0; $fila < 3; $fila++): ?>
                    <tr>
                        <?php for ($col = 0; $col < 9; $col++): 
                            $num = $datos[$fila][$col] ?? null;
                        ?>
                            <td class="<?= $num === null ? 'vacio-celda' : '' ?>">
                                <?= $num !== null ? $num : '' ?>
                            </td>
                        <?php endfor; ?>
                    </tr>
                <?php endfor; ?>
            </table>
        </div>
        
        <!-- ⭐ PANEL DE DEPURACIÓN (puedes quitarlo cuando todo funcione) -->
        <div class="debug-panel">
            <h4>🔍 Depuración - Números extraídos:</h4>
            <pre>
<?php 
echo "Fila 0: " . implode(', ', $numerosActuales[0]) . "\n";
echo "Fila 1: " . implode(', ', $numerosActuales[1]) . "\n";
echo "Fila 2: " . implode(', ', $numerosActuales[2]) . "\n";
echo "\nJSON original:\n" . json_encode($datos, JSON_PRETTY_PRINT);
?>
            </pre>
        </div>
        
        <div class="info-box">
            <h4>📋 Instrucciones de edición:</h4>
            <ul>
                <li>Puedes cambiar el <strong>número del cartón</strong></li>
                <li>Puedes <strong>asignar o quitar</strong> el jugador</li>
                <li>Puedes modificar los <strong>15 números</strong> del cartón</li>
                <li>Los números deben estar entre <strong>1 y 90</strong> sin repetir</li>
                <li>Cada fila debe tener exactamente <strong>5 números</strong></li>
                <li>💡 Presiona <strong>Enter</strong> para saltar al siguiente campo</li>
            </ul>
        </div>
        
        <form method="POST" id="formEditar">
            <input type="hidden" name="accion" value="actualizar">
            
            <div class="form-group">
                <label>🎟️ Número de Cartón:</label>
                <input type="text" name="numero_carton" 
                       value="<?= htmlspecialchars($carton['numero_carton']) ?>" 
                       placeholder="Ej: 001, A-001" required>
            </div>
            
            <div class="form-group">
                <label>👤 Jugador Asignado:</label>
                <select name="jugador_id">
                    <option value="">-- Sin asignar (Disponible) --</option>
                    <?php foreach ($jugadores as $j): ?>
                        <option value="<?= $j['id'] ?>" 
                            <?= $carton['jugador_id'] == $j['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($j['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="tabla-carton">
                <h3>📝 Números del Cartón</h3>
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
                            <td><strong style="color:#1e3c72; font-size:16px;">Fila <?= $fila + 1 ?></strong></td>
                            <?php for ($col = 0; $col < 5; $col++): 
                                $valor = $numerosActuales[$fila][$col] ?? '';
                            ?>
                            <td>
                                <input type="number" 
                                       name="num_<?= $fila ?>_<?= $col ?>" 
                                       value="<?= htmlspecialchars((string)$valor) ?>"
                                       min="1" max="90" 
                                       required
                                       class="input-numero"
                                       data-fila="<?= $fila ?>"
                                       data-col="<?= $col ?>">
                            </td>
                            <?php endfor; ?>
                        </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="botones">
                <button type="submit" class="btn-primary">💾 Guardar Cambios</button>
                <a href="cartones.php" class="btn-secondary">❌ Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script>
// Navegación con Enter entre inputs
document.querySelectorAll('.input-numero').forEach((input, index, inputs) => {
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const siguiente = inputs[index + 1];
            if (siguiente) {
                siguiente.focus();
                siguiente.select();
            } else {
                document.getElementById('formEditar').submit();
            }
        }
    });
    
    input.addEventListener('focus', function() {
        this.select();
    });
});
</script>
</body>
</html>