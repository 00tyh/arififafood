<?php
// Configuration de la base de données
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_NAME', 'arififa_tood');

// Créer la connexion
$conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD);

// Vérifier la connexion
if ($conn->connect_error) {
    die("Erreur de connexion : " . $conn->connect_error);
}

// Créer la base de données si elle n'existe pas
$sql = "CREATE DATABASE IF NOT EXISTS " . DB_NAME;
if ($conn->query($sql) === TRUE) {
    // Sélectionner la base de données
    $conn->select_db(DB_NAME);
} else {
    die("Erreur lors de la création de la base de données : " . $conn->error);
}

// Créer les tables si elles n'existent pas
$tables = [
    "CREATE TABLE IF NOT EXISTS users (
        id INT PRIMARY KEY AUTO_INCREMENT,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin', 'caissier') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    
    "CREATE TABLE IF NOT EXISTS menu (
        id INT PRIMARY KEY AUTO_INCREMENT,
        category VARCHAR(50) NOT NULL,
        name VARCHAR(100) NOT NULL,
        price DECIMAL(10, 0) NOT NULL,
        stock INT NOT NULL DEFAULT 100,
        min_stock INT NOT NULL DEFAULT 10,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )",
    
    "CREATE TABLE IF NOT EXISTS commandes (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
        subtotal DECIMAL(10, 0) NOT NULL DEFAULT 0,
        total DECIMAL(10, 0) NOT NULL DEFAULT 0,
        statut ENUM('en attente', 'complétée', 'annulée') DEFAULT 'en attente',
        FOREIGN KEY (user_id) REFERENCES users(id)
    )",
    
    "CREATE TABLE IF NOT EXISTS details_commande (
        id INT PRIMARY KEY AUTO_INCREMENT,
        commande_id INT NOT NULL,
        menu_id INT NOT NULL,
        quantity INT NOT NULL,
        price DECIMAL(10, 0) NOT NULL,
        FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
        FOREIGN KEY (menu_id) REFERENCES menu(id)
    )",
    
    "CREATE TABLE IF NOT EXISTS journal_vente (
        id INT PRIMARY KEY AUTO_INCREMENT,
        commande_id INT NOT NULL,
        user_id INT NOT NULL,
        date_vente DATETIME DEFAULT CURRENT_TIMESTAMP,
        montant DECIMAL(10, 0) NOT NULL,
        FOREIGN KEY (commande_id) REFERENCES commandes(id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )",
    
    "CREATE TABLE IF NOT EXISTS stock_mouvements (
        id INT PRIMARY KEY AUTO_INCREMENT,
        menu_id INT NOT NULL,
        ancien_stock INT NOT NULL,
        nouveau_stock INT NOT NULL,
        raison VARCHAR(100),
        date_mouvement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        user_id INT NOT NULL,
        FOREIGN KEY (menu_id) REFERENCES menu(id),
        FOREIGN KEY (user_id) REFERENCES users(id)
    )"
];

foreach ($tables as $table) {
    if ($conn->query($table) !== TRUE) {
        die("Erreur lors de la création de la table : " . $conn->error);
    }
}

// Insérer les données du menu par défaut si vides
$check_menu = $conn->query("SELECT COUNT(*) as count FROM menu");
$result = $check_menu->fetch_assoc();

if ($result['count'] == 0) {
    $menu_data = [
        // Spaghetti
        ['Spaghetti', 'Spaghetti Rognon', 500],
        ['Spaghetti', 'Spaghetti Viande', 700],
        ['Spaghetti', 'Spaghetti Œuf', 500],
        ['Spaghetti', 'Spaghetti Rognon Œuf', 700],
        ['Spaghetti', 'Spaghetti Sardine', 700],
        ['Spaghetti', 'Rognon Simple', 500],
        ['Spaghetti', 'Omelette', 300],
        ['Spaghetti', 'Petit Pois Rognon', 700],
        ['Spaghetti', 'Petit Pois Viande', 1000],
        // Café
        ['Café', 'Petite Tasse', 200],
        ['Café', 'Grande Tasse', 300],
        ['Café', 'Cappuccino', 500],
        // Boissons
        ['Boisson', 'Fanta Orange (Petite canette)', 500],
        ['Boisson', 'Fanta Orange (Gros bidon)', 2000],
        ['Boisson', 'Coca (Petite canette)', 500],
        ['Boisson', 'Coca (Gros bidon)', 2000],
        ['Boisson', 'Sprite (Petite canette)', 500],
        ['Boisson', 'Sprite (Gros bidon)', 2000],
        ['Boisson', 'Jus Tropical (Petite canette)', 500],
        ['Boisson', 'Jus Tropical (Gros bidon)', 2000],
        // Eau
        ['Eau', 'Eau Petite Bouteille', 200],
        ['Eau', 'Eau Grande Bouteille', 500]
    ];
    
    $stmt = $conn->prepare("INSERT INTO menu (category, name, price, stock, min_stock) VALUES (?, ?, ?, 100, 10)");
    
    foreach ($menu_data as $item) {
        $stmt->bind_param("ssi", $item[0], $item[1], $item[2]);
        $stmt->execute();
    }
    $stmt->close();
}

session_start();
?>
