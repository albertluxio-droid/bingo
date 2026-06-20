<?php
session_start();

// ============================================
// INICIALIZACIÓN DEL JUEGO
// ============================================
if (!isset($_SESSION['bolillero'])) {
    $_SESSION['bolillero'] = range(1, 90); // Bolas disponibles
    shuffle($_SESSION['bolillero']);
    $_SESSION['sacadas'] = [];             // Bolas ya sacadas
    $_SESSION['indice'] = 0;               // Índice de la próxima bola
}

if (!isset($_SESSION['cartones'])) {
    $_SESSION['cartones'] = [];
}

if (!isset($_SESSION['marcados'])) {
    $_SESSION['marcados'] = []; // Números marcados por el jugador
}

// ============================================
// FUNCIÓN: Generar un cartón de bingo (90 bolas)
// Formato: 3 filas x 9 columnas, 5 números por fila
// ============================================
function generarCarton() {
    $carton = array_fill(0, 3, array_fill(0, 9, null));
    
    // Paso 1: Definir rangos por columna
    $rangos = [
        [1, 9], [10, 19], [20, 29], [30, 39], [40, 49],
        [50, 59], [60, 69], [70, 79], [80, 90]
    ];
    
    // Paso 2: Cada columna debe tener al menos 1 número y máximo 3
    $numerosPorColumna = array_fill(0, 9, 0);
    for ($fila = 0; $fila < 3; $fila++) {
        $columnasDisponibles = range(0, 8);
        shuffle($columnasDisponibles);
        
        // Asegurar que cada fila tenga exactamente 5 números
        $columnasFila = array_slice($columnasDisponibles, 0, 5);
        sort($columnasFila);
        
        foreach ($columnasFila as $col) {
            // Verificar que la columna no tenga ya 3 números
            if ($numerosPorColumna[$col] >= 3) {
                // Buscar otra columna disponible
                foreach ($columnasDisponibles as $colAlt) {
                    if (!in_array($colAlt, $columnasFila) && $numerosPorColumna[$colAlt] < 3) {
                        $col = $colAlt;
                        break;
                    }
                }
            }
            $carton[$fila][$col] = 0; // Marcador temporal
            $numerosPorColumna[$col]++;
        }
    }
    
    // Paso 3: Asignar números reales a cada columna
    for ($col = 0; $col < 9; $col++) {
        $min = $rangos[$col][0];
        $max = $rangos[$col][1];
        $cantidad = $numerosPorColumna[$col];
        
        $numerosPosibles = range($min, $max);
        shuffle($numerosPosibles);
        $elegidos = array_slice($numerosPosibles, 0, $cantidad);
        sort($elegidos);
        
        $filaIdx = 0;
        for ($fila = 0; $fila < 3; $fila++) {
            if ($carton[$fila][$col] === 0) {
                $carton[$fila][$col] = $elegidos[$filaIdx];
                $filaIdx++;
            }
        }
    }
    
    return $carton;
}

// ============================================
// PROCESAR ACCIONES
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    
    if ($accion === 'sacar_bola') {
        if ($_SESSION['indice'] < count($_SESSION['bolillero'])) {
            $bola = $_SESSION['bolillero'][$_SESSION['indice']];
            $_SESSION['sacadas'][] = $bola;
            $_SESSION['indice']++;
        }
    }
    
    if ($accion === 'generar_carton') {
        if (count($_SESSION['cartones']) < 6) {
            $_SESSION['cartones'][] = generarCarton();
        }
    }
    
    if ($accion === 'marcar') {
        $num = (int)$_POST['numero'];
        if (in_array($num, $_SESSION['sacadas'])) {
            if (!in_array($num, $_SESSION['marcados'])) {
                $_SESSION['marcados'][] = $num;
            } else {
                $_SESSION['marcados'] = array_diff($_SESSION['marcados'], [$num]);
                $_SESSION['marcados'] = array_values($_SESSION['marcados']);
            }
        }
    }
    
    if ($accion === 'reiniciar') {
        session_destroy();
        session_start();
        header('Location: bingo.php');
        exit;
    }
    
    header('Location: bingo.php');
    exit;
}

$ultimaBola = !empty($_SESSION['sacadas']) ? end($_SESSION['sacadas']) : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>🎱 Bingo - 90 Bolas</title>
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
    
    .contenedor {
        max-width: 1200px;
        margin: 0 auto;
    }
    
    /* Bolillero */
    .bolillero {
        background: rgba(0,0,0,0.3);
        padding: 20px;
        border-radius: 15px;
        margin-bottom: 20px;
        text-align: center;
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
    .bola-actual.vacia {
        background: #555;
        color: #999;
        animation: none;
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
    
    /* Botones */
    .botones {
        text-align: center;
        margin: 20px 0;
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
    .btn-carton { background: #2196f3; color: white; }
    .btn-carton:hover { background: #1976d2; }
    .btn-reset { background: #f44336; color: white; }
    .btn-reset:hover { background: #d32f2f; }
    button:disabled { background: #666; cursor: not-allowed; }
    
    /* Cartones */
    .cartones {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(380px, 1fr));
        gap: 20px;
        margin-top: 20px;
    }
    .carton {
        background: #fff;
        color: #000;
        border-radius: 10px;
        padding: 15px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    }
    .carton h3 {
        text-align: center;
        margin: 0 0 10px 0;
        color: #1e3c72;
    }
    .carton table {
        width: 100%;
        border-collapse: collapse;
    }
    .carton td {
        border: 1px solid #ccc;
        text-align: center;
        padding: 10px;
        font-size: 20px;
        font-weight: bold;
        width: 11%;
        cursor: pointer;
        transition: all 0.2s;
    }
    .carton td.vacio {
        background: #f5f5f5;
        cursor: default;
    }
    .carton td.marcable:hover {
        background: #fff9c4;
    }
    .carton td.marcado {
        background: #ff5722;
        color: white;
    }
    .carton td.sacada {
        background: #c8e6c9;
    }
    
    .info {
        text-align: center;
        margin: 10px;
        font-size: 14px;
        opacity: 0.9;
    }
</style>
</head>
<body>
<div class="contenedor">
    <h1>🎱 BINGO - 90 Bolas</h1>
    
    <!-- BOLILLERO -->
    <div class="bolillero">
        <h2>Bolillero</h2>
        <div>
            <?php if ($ultimaBola): ?>
                <div class="bola-actual"><?= $ultimaBola ?></div>
            <?php else: ?>
                <div class="bola-actual vacia">?</div>
            <?php endif; ?>
        </div>
        <div class="info">
            Bolas sacadas: <?= count($_SESSION['sacadas']) ?> / 90
        </div>
        
        <div class="bolas-sacadas">
            <?php foreach ($_SESSION['sacadas'] as $i => $bola): ?>
                <div class="bola-mini <?= $i === count($_SESSION['sacadas'])-1 ? 'ultima' : '' ?>">
                    <?= $bola ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- BOTONES -->
    <div class="botones">
        <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="sacar_bola">
            <button type="submit" class="btn-sacar" 
                <?= $_SESSION['indice'] >= 90 ? 'disabled' : '' ?>>
                🎲 Sacar Bola
            </button>
        </form>
        <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="generar_carton">
            <button type="submit" class="btn-carton"
                <?= count($_SESSION['cartones']) >= 6 ? 'disabled' : '' ?>>
                📄 Generar Cartón
            </button>
        </form>
        <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="reiniciar">
            <button type="submit" class="btn-reset" onclick="return confirm('¿Reiniciar el juego?')">
                🔄 Reiniciar
            </button>
        </form>
    </div>
    
    <!-- CARTONES -->
    <div class="cartones">
        <?php foreach ($_SESSION['cartones'] as $idx => $carton): ?>
            <div class="carton">
                <h3>Cartón #<?= $idx + 1 ?></h3>
                <table>
                    <?php for ($fila = 0; $fila < 3; $fila++): ?>
                        <tr>
                            <?php for ($col = 0; $col < 9; $col++): 
                                $num = $carton[$fila][$col];
                                if ($num === null): ?>
                                    <td class="vacio"></td>
                                <?php else: 
                                    $esSacada = in_array($num, $_SESSION['sacadas']);
                                    $esMarcado = in_array($num, $_SESSION['marcados']);
                                    $clase = '';
                                    if ($esMarcado) $clase = 'marcado';
                                    elseif ($esSacada) $clase = 'sacada marcable';
                                    else $clase = 'marcable';
                                ?>
                                    <td class="<?= $clase ?>" onclick="marcarNumero(<?= $num ?>)">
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
    
    <?php if (empty($_SESSION['cartones'])): ?>
        <div class="info" style="margin-top: 30px; font-size: 18px;">
            👆 Haz clic en "Generar Cartón" para comenzar
        </div>
    <?php endif; ?>
</div>

<script>
function marcarNumero(num) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.innerHTML = `
        <input type="hidden" name="accion" value="marcar">
        <input type="hidden" name="numero" value="${num}">
    `;
    document.body.appendChild(form);
    form.submit();
}
</script>
</body>
</html>