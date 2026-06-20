<?php
require_once 'config.php';

echo "<h1>🔄 Regenerando todos los cartones...</h1>";
echo "<style>body{font-family:Arial;padding:20px;background:#1e3c72;color:white;}</style>";

// Obtener todos los cartones
$cartones = $pdo->query("SELECT * FROM cartones ORDER BY numero_carton")->fetchAll();

$actualizados = 0;
$errores = 0;

foreach ($cartones as $carton) {
    $datos = json_decode($carton['datos_json'], true);
    
    // Extraer TODOS los números del cartón (sin importar la columna)
    $todosNumeros = [];
    for ($fila = 0; $fila < 3; $fila++) {
        for ($col = 0; $col < 9; $col++) {
            $num = $datos[$fila][$col] ?? null;
            if ($num !== null && $num !== '') {
                $todosNumeros[] = (int)$num;
            }
        }
    }
    
    if (count($todosNumeros) !== 15) {
        echo "❌ Cartón #{$carton['numero_carton']} no tiene 15 números (tiene " . count($todosNumeros) . ")<br>";
        $errores++;
        continue;
    }
    
    // Ordenar numéricamente
    sort($todosNumeros);
    
    // Dividir en 3 filas de 5 números cada una
    $nuevasFilas = [
        array_slice($todosNumeros, 0, 5),   // Fila 1: primeros 5
        array_slice($todosNumeros, 5, 5),   // Fila 2: siguientes 5
        array_slice($todosNumeros, 10, 5)   // Fila 3: últimos 5
    ];
    
    // Convertir usando la función CORREGIDA
    $nuevoCarton = convertirACarton3x9($nuevasFilas);
    
    // Actualizar en BD
    $stmt = $pdo->prepare("UPDATE cartones SET datos_json = ? WHERE id = ?");
    $stmt->execute([json_encode($nuevoCarton), $carton['id']]);
    
    echo "✅ Cartón #{$carton['numero_carton']} regenerado<br>";
    $actualizados++;
}

echo "<hr>";
echo "<h2>📊 Resumen:</h2>";
echo "<p><strong>✅ Actualizados:</strong> $actualizados</p>";
echo "<p><strong>❌ Errores:</strong> $errores</p>";
echo "<br>";
echo "<p style='background:#4caf50;padding:15px;border-radius:8px;text-align:center;'>";
echo "<a href='cartones.php' style='color:white;text-decoration:none;font-size:18px;font-weight:bold;'>";
echo "← Volver a ver los cartones</a></p>";
echo "<br>";
echo "<p style='background:#f44336;padding:15px;border-radius:8px;'>";
echo "⚠️ <strong>IMPORTANTE:</strong> Borra este archivo (regenerar_cartones.php) después de usarlo por seguridad.</p>";
?>