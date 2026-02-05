-- ============================================
-- BASE DE DONNÉES ARIFIFA TOOD
-- ============================================

CREATE DATABASE IF NOT EXISTS arififa_tood;
USE arififa_tood;

-- ============================================
-- TABLE UTILISATEURS
-- ============================================
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'caissier') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- TABLE MENU
-- ============================================
CREATE TABLE IF NOT EXISTS menu (
    id INT PRIMARY KEY AUTO_INCREMENT,
    category VARCHAR(50) NOT NULL,
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10, 0) NOT NULL,
    stock INT NOT NULL DEFAULT 100,
    min_stock INT NOT NULL DEFAULT 10,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ============================================
-- TABLE COMMANDES
-- ============================================
CREATE TABLE IF NOT EXISTS commandes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    date_commande DATETIME DEFAULT CURRENT_TIMESTAMP,
    subtotal DECIMAL(10, 0) NOT NULL DEFAULT 0,
    total DECIMAL(10, 0) NOT NULL DEFAULT 0,
    statut ENUM('en attente', 'complétée', 'annulée') DEFAULT 'en attente',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- TABLE DÉTAILS COMMANDES
-- ============================================
CREATE TABLE IF NOT EXISTS details_commande (
    id INT PRIMARY KEY AUTO_INCREMENT,
    commande_id INT NOT NULL,
    menu_id INT NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10, 0) NOT NULL,
    FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE
);

-- ============================================
-- TABLE JOURNAL DE VENTE
-- ============================================
CREATE TABLE IF NOT EXISTS journal_vente (
    id INT PRIMARY KEY AUTO_INCREMENT,
    commande_id INT NOT NULL,
    user_id INT NOT NULL,
    date_vente DATETIME DEFAULT CURRENT_TIMESTAMP,
    montant DECIMAL(10, 0) NOT NULL,
    FOREIGN KEY (commande_id) REFERENCES commandes(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- TABLE MOUVEMENTS DE STOCK
-- ============================================
CREATE TABLE IF NOT EXISTS stock_mouvements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    menu_id INT NOT NULL,
    ancien_stock INT NOT NULL,
    nouveau_stock INT NOT NULL,
    raison VARCHAR(100),
    date_mouvement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    user_id INT NOT NULL,
    FOREIGN KEY (menu_id) REFERENCES menu(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- INSERTION DU MENU PAR DÉFAUT
-- ============================================

-- SPAGHETTI
INSERT INTO menu (category, name, price, stock, min_stock) VALUES 
('Spaghetti', 'Spaghetti Rognon', 500, 100, 10),
('Spaghetti', 'Spaghetti Viande', 700, 100, 10),
('Spaghetti', 'Spaghetti Œuf', 500, 100, 10),
('Spaghetti', 'Spaghetti Rognon Œuf', 700, 100, 10),
('Spaghetti', 'Spaghetti Sardine', 700, 100, 10),
('Spaghetti', 'Rognon Simple', 500, 100, 10),
('Spaghetti', 'Omelette', 300, 100, 10),
('Spaghetti', 'Petit Pois Rognon', 700, 100, 10),
('Spaghetti', 'Petit Pois Viande', 1000, 100, 10);

-- CAFÉ
INSERT INTO menu (category, name, price, stock, min_stock) VALUES 
('Café', 'Petite Tasse', 200, 100, 10),
('Café', 'Grande Tasse', 300, 100, 10),
('Café', 'Cappuccino', 500, 100, 10);

-- BOISSONS
INSERT INTO menu (category, name, price, stock, min_stock) VALUES 
('Boisson', 'Fanta Orange (Petite canette)', 500, 100, 10),
('Boisson', 'Fanta Orange (Gros bidon)', 2000, 50, 5),
('Boisson', 'Coca (Petite canette)', 500, 100, 10),
('Boisson', 'Coca (Gros bidon)', 2000, 50, 5),
('Boisson', 'Sprite (Petite canette)', 500, 100, 10),
('Boisson', 'Sprite (Gros bidon)', 2000, 50, 5),
('Boisson', 'Jus Tropical (Petite canette)', 500, 100, 10),
('Boisson', 'Jus Tropical (Gros bidon)', 2000, 50, 5);

-- EAU
INSERT INTO menu (category, name, price, stock, min_stock) VALUES 
('Eau', 'Eau Petite Bouteille', 200, 100, 10),
('Eau', 'Eau Grande Bouteille', 500, 50, 5);

-- ============================================
-- INDEX POUR OPTIMISATION
-- ============================================
CREATE INDEX idx_commandes_user ON commandes(user_id);
CREATE INDEX idx_commandes_date ON commandes(date_commande);
CREATE INDEX idx_details_commande ON details_commande(commande_id);
CREATE INDEX idx_menu_category ON menu(category);
CREATE INDEX idx_journal_user ON journal_vente(user_id);
CREATE INDEX idx_journal_date ON journal_vente(date_vente);

-- ============================================
-- FIN DE L'INSTALLATION
-- ============================================
