<?php
// ============================================
// CONFIGURACIÓN DE BASE DE DATOS
// ============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'u422311770_crm_auto_finan');
define('DB_USER', 'u422311770_Luichi');
define('DB_PASS', 'VizmeL39WTmDP8e!');
define('DB_CHARSET', 'utf8mb4');

// ⭐ Usamos prefijo "bingo_" para no chocar con las tablas del CRM
define('TABLA_JUGADORES', 'bingo_jugadores');
define('TABLA_CARTONES', 'bingo_cartones');
define('TABLA_JUGADAS', 'bingo_jugadas');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (PDOException $e) {
    die("❌ Error de conexión: " . $e->getMessage());
}

// ============================================
// FUNCIÓN: Generar cartón automático (90 bolas)
// ============================================
function generarCarton() {
    $carton = array_fill(0, 3, array_fill(0, 9, null));
    $rangos = [
        [1, 9], [10, 19], [20, 29], [30, 39], [40, 49],
        [50, 59], [60, 69], [70, 79], [80, 90]
    ];
    
    $numerosPorColumna = array_fill(0, 9, 0);
    
    for ($fila = 0; $fila < 3; $fila++) {
        $columnasDisponibles = range(0, 8);
        shuffle($columnasDisponibles);
        $columnasFila = array_slice($columnasDisponibles, 0, 5);
        sort($columnasFila);
        
        foreach ($columnasFila as $col) {
            if ($numerosPorColumna[$col] >= 3) {
                foreach ($columnasDisponibles as $colAlt) {
                    if (!in_array($colAlt, $columnasFila) && $numerosPorColumna[$colAlt] < 3) {
                        $col = $colAlt;
                        break;
                    }
                }
            }
            $carton[$fila][$col] = 0;
            $numerosPorColumna[$col]++;
        }
    }
    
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
// FUNCIÓN: Validar cartón manual
// ============================================
function validarCartonManual($numeros) {
    $errores = [];
    $todosNumeros = [];
    
    foreach ($numeros as $fila => $nums) {
        foreach ($nums as $num) {
            if (!empty($num)) {
                $todosNumeros[] = (int)$num;
            }
        }
    }
    
    if (count($todosNumeros) !== 15) {
        $errores[] = "El cartón debe tener exactamente 15 números (tiene " . count($todosNumeros) . ")";
        return $errores;
    }
    
    foreach ($todosNumeros as $num) {
        if ($num < 1 || $num > 90) {
            $errores[] = "Todos los números deben estar entre 1 y 90 (encontrado: $num)";
            return $errores;
        }
    }
    
    if (count($todosNumeros) !== count(array_unique($todosNumeros))) {
        $errores[] = "No puede haber números repetidos en el cartón";
        return $errores;
    }
    
    for ($fila = 0; $fila < 3; $fila++) {
        $count = 0;
        foreach ($numeros[$fila] as $num) {
            if (!empty($num)) $count++;
        }
        if ($count !== 5) {
            $errores[] = "La fila " . ($fila + 1) . " debe tener 5 números (tiene $count)";
        }
    }
    
    return $errores;
}

// ============================================
// ⭐ FUNCIÓN CORREGIDA: Convertir a estructura 3x9
// ============================================
function convertirACarton3x9($numeros) {
    $carton = array_fill(0, 3, array_fill(0, 9, null));
    
    for ($fila = 0; $fila < 3; $fila++) {
        $numsFila = array_filter($numeros[$fila], function($n) { 
            return !empty($n) && $n !== ''; 
        });
        $numsFila = array_values($numsFila);
        sort($numsFila);
        
        foreach ($numsFila as $num) {
            $num = (int)$num;
            $col = intdiv($num, 10);
            if ($col > 8) $col = 8;
            
            if ($carton[$fila][$col] !== null) {
                $encontrado = false;
                for ($otraFila = 0; $otraFila < 3; $otraFila++) {
                    if ($otraFila !== $fila && $carton[$otraFila][$col] === null) {
                        $carton[$otraFila][$col] = $num;
                        $encontrado = true;
                        break;
                    }
                }
                if (!$encontrado) {
                    $carton[$fila][$col] = $num;
                }
            } else {
                $carton[$fila][$col] = $num;
            }
        }
    }
    
    return $carton;
}

// ============================================
// FUNCIÓN: Verificar línea
// ============================================
function verificarLinea($carton, $marcados) {
    for ($fila = 0; $fila < 3; $fila++) {
        $numerosEnFila = 0;
        $marcadosEnFila = 0;
        
        for ($col = 0; $col < 9; $col++) {
            $num = $carton[$fila][$col] ?? null;
            if ($num !== null) {
                $numerosEnFila++;
                if (in_array($num, $marcados)) {
                    $marcadosEnFila++;
                }
            }
        }
        
        if ($numerosEnFila > 0 && $numerosEnFila === $marcadosEnFila) {
            return true;
        }
    }
    return false;
}

// ============================================
// FUNCIÓN: Verificar bingo
// ============================================
function verificarBingo($carton, $marcados) {
    $totalNumeros = 0;
    $totalMarcados = 0;
    
    for ($fila = 0; $fila < 3; $fila++) {
        for ($col = 0; $col < 9; $col++) {
            $num = $carton[$fila][$col] ?? null;
            if ($num !== null) {
                $totalNumeros++;
                if (in_array($num, $marcados)) {
                    $totalMarcados++;
                }
            }
        }
    }
    
    return $totalNumeros > 0 && $totalNumeros === $totalMarcados;
}

// ============================================
// FUNCIÓN: Detectar fila de línea
// ============================================
function detectarFilaLinea($carton, $marcados) {
    for ($fila = 0; $fila < 3; $fila++) {
        $numerosEnFila = 0;
        $marcadosEnFila = 0;
        
        for ($col = 0; $col < 9; $col++) {
            $num = $carton[$fila][$col] ?? null;
            if ($num !== null) {
                $numerosEnFila++;
                if (in_array($num, $marcados)) {
                    $marcadosEnFila++;
                }
            }
        }
        
        if ($numerosEnFila > 0 && $numerosEnFila === $marcadosEnFila) {
            return $fila + 1;
        }
    }
    return null;
}
?>