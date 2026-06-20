<?php
require_once 'config.php';

echo "<h1>🔧 Instalando tablas de Bingo...</h1>";
echo "<style>body{font-family:Arial;padding:20px;background:#1e3c72;color:white;}</style>";

try {
    // Tabla de jugadores
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS " . TABLA_JUGADORES . " (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(100) NOT NULL,
            numeros_marcados TEXT DEFAULT '[]',
            activo TINYINT(1) DEFAULT 1,
            fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Tabla '" . TABLA_JUGADORES . "' creada<br>";
    
    // Tabla de cartones
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS " . TABLA_CARTONES . " (
            id INT AUTO_INCREMENT PRIMARY KEY,
            numero_carton VARCHAR(20) DEFAULT NULL,
            jugador_id INT DEFAULT NULL,
            numeros_carton TEXT NOT NULL,
            tipo ENUM('manual','automatico') DEFAULT 'automatico',
            estado ENUM('disponible','activo','ganador_linea','ganador_bingo') DEFAULT 'activo',
            fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
            fecha_asignacion DATETIME NULL,
            INDEX idx_numero_carton (numero_carton),
            INDEX idx_jugador (jugador_id),
            INDEX idx_estado (estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Tabla '" . TABLA_CARTONES . "' creada<br>";
    
    // Tabla de jugadas
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS " . TABLA_JUGADAS . " (
            id INT AUTO_INCREMENT PRIMARY KEY,
            jugador_id INT NOT NULL,
            carton_id INT NOT NULL,
            tipo ENUM('linea','bingo') NOT NULL,
            numero_bola INT NOT NULL,
            fecha_jugada DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_jugador (jugador_id),
            INDEX idx_carton (carton_id),
            INDEX idx_tipo (tipo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    echo "✅ Tabla '" . TABLA_JUGADAS . "' creada<br>";
    
    echo "<hr>";
    echo "<h2 style='color:#4caf50;'>✅ ¡Instalación completada!</h2>";
    echo "<p style='background:#f44336;padding:15px;border-radius:8px;'>";
    echo "⚠️ <strong>IMPORTANTE:</strong> Borra este archivo (instalar.php) después de instalar por seguridad.</p>";
    echo "<p><a href='admin.php' style='color:#ffeb3b;font-size:18px;'>→ Ir al Panel de Administración</a></p>";
    echo "<p><a href='movil.php' style='color:#ffeb3b;font-size:18px;display:block;margin-top:10px;'>→ Ir a Vista Móvil (Jugadores)</a></p>";
    
} catch (PDOException $e) {
    echo "<h2 style='color:#f44336;'>❌ Error: " . $e->getMessage() . "</h2>";
}
?>