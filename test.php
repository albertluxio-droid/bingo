<?php
echo "✅ PHP funciona<br>";
echo "Ruta actual: " . __DIR__ . "<br>";
echo "Versión PHP: " . phpversion() . "<br>";

require_once 'config.php';
echo "✅ Conexión a BD funciona<br>";

try {
    $pdo->query("SELECT 1");
    echo "✅ Consulta SQL funciona<br>";
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "<br>";
}
?>