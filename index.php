<?php
require_once 'config.php';

// Gérer les actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];
        
        // Inscription
        if ($action === 'register') {
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $password = $_POST['password'];
            $confirm_password = $_POST['confirm_password'];
            $role = $_POST['role'];
            
            $errors = [];
            
            if (empty($username) || strlen($username) < 3) {
                $errors[] = "Le nom d'utilisateur doit avoir au moins 3 caractères";
            }
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Email invalide";
            }
            if (empty($password) || strlen($password) < 6) {
                $errors[] = "Le mot de passe doit avoir au moins 6 caractères";
            }
            if ($password !== $confirm_password) {
                $errors[] = "Les mots de passe ne correspondent pas";
            }
            
            if (empty($errors)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $username, $email, $hashed_password, $role);
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Inscription réussie ! Connectez-vous maintenant.";
                    $_SESSION['page'] = 'login';
                } else {
                    if ($conn->errno === 1062) {
                        $errors[] = "Ce nom d'utilisateur existe déjà";
                    } else {
                        $errors[] = "Erreur lors de l'inscription";
                    }
                }
                $stmt->close();
            }
            
            if (!empty($errors)) {
                $_SESSION['errors'] = $errors;
            }
        }
        
        // Connexion
        else if ($action === 'login') {
            $username = trim($_POST['username']);
            $password = $_POST['password'];
            
            $stmt = $conn->prepare("SELECT id, username, role, password FROM users WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['page'] = 'accueil';
                } else {
                    $_SESSION['errors'] = ["Mot de passe incorrect"];
                }
            } else {
                $_SESSION['errors'] = ["Nom d'utilisateur non trouvé"];
            }
            $stmt->close();
        }
        
        // Déconnexion
        else if ($action === 'logout') {
            session_destroy();
            header("Location: index.php");
            exit;
        }
        
        // Ajouter une commande
        else if ($action === 'add_commande' && isset($_SESSION['user_id'])) {
            $items = $_POST['items'] ?? [];
            $total = 0;
            $subtotal = 0;
            
            if (!empty($items)) {
                // Créer la commande
                $user_id = $_SESSION['user_id'];
                $stmt = $conn->prepare("INSERT INTO commandes (user_id, subtotal, total) VALUES (?, 0, 0)");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $commande_id = $conn->insert_id;
                $stmt->close();
                
                // Ajouter les détails et mettre à jour le stock
                foreach ($items as $menu_id => $qty) {
                    if ($qty > 0) {
                        // Récupérer le prix
                        $stmt = $conn->prepare("SELECT price, stock FROM menu WHERE id = ?");
                        $stmt->bind_param("i", $menu_id);
                        $stmt->execute();
                        $item = $stmt->get_result()->fetch_assoc();
                        $stmt->close();
                        
                        $price = $item['price'];
                        $item_total = $price * $qty;
                        $total += $item_total;
                        $subtotal += $item_total;
                        
                        // Ajouter aux détails
                        $stmt = $conn->prepare("INSERT INTO details_commande (commande_id, menu_id, quantity, price) VALUES (?, ?, ?, ?)");
                        $stmt->bind_param("iiii", $commande_id, $menu_id, $qty, $price);
                        $stmt->execute();
                        $stmt->close();
                        
                        // Mettre à jour le stock
                        $new_stock = $item['stock'] - $qty;
                        $stmt = $conn->prepare("UPDATE menu SET stock = ? WHERE id = ?");
                        $stmt->bind_param("ii", $new_stock, $menu_id);
                        $stmt->execute();
                        $stmt->close();
                        
                        // Enregistrer le mouvement de stock
                        $reason = "Vente";
                        $stmt = $conn->prepare("INSERT INTO stock_mouvements (menu_id, ancien_stock, nouveau_stock, raison, user_id) VALUES (?, ?, ?, ?, ?)");
                        $stmt->bind_param("iiiisi", $menu_id, $item['stock'], $new_stock, $reason, $user_id);
                        $stmt->execute();
                        $stmt->close();
                    }
                }
                
                // Mettre à jour les totaux de la commande
                $stmt = $conn->prepare("UPDATE commandes SET subtotal = ?, total = ?, statut = 'complétée' WHERE id = ?");
                $stmt->bind_param("iii", $subtotal, $total, $commande_id);
                $stmt->execute();
                $stmt->close();
                
                // Enregistrer dans le journal de vente
                $stmt = $conn->prepare("INSERT INTO journal_vente (commande_id, user_id, montant) VALUES (?, ?, ?)");
                $stmt->bind_param("iii", $commande_id, $user_id, $total);
                $stmt->execute();
                $stmt->close();
                
                $_SESSION['success'] = "Commande enregistrée avec succès !";
                $_SESSION['page'] = 'journal';
            }
        }
        
        // Modifier le menu
        else if ($action === 'update_menu' && $_SESSION['role'] === 'admin') {
            $menu_id = $_POST['menu_id'];
            $name = $_POST['name'];
            $price = $_POST['price'];
            
            $stmt = $conn->prepare("UPDATE menu SET name = ?, price = ? WHERE id = ?");
            $stmt->bind_param("sii", $name, $price, $menu_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Article mis à jour avec succès !";
            }
            $stmt->close();
        }
        
        // Ajouter un article au menu
        else if ($action === 'add_menu_item' && $_SESSION['role'] === 'admin') {
            $category = $_POST['category'];
            $name = $_POST['name'];
            $price = $_POST['price'];
            $stock = $_POST['stock'] ?? 100;
            $min_stock = $_POST['min_stock'] ?? 10;
            
            $stmt = $conn->prepare("INSERT INTO menu (category, name, price, stock, min_stock) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssiii", $category, $name, $price, $stock, $min_stock);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Article ajouté avec succès !";
            }
            $stmt->close();
        }
        
        // Supprimer un article du menu
        else if ($action === 'delete_menu_item' && $_SESSION['role'] === 'admin') {
            $menu_id = $_POST['menu_id'];
            
            $stmt = $conn->prepare("DELETE FROM menu WHERE id = ?");
            $stmt->bind_param("i", $menu_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Article supprimé avec succès !";
            }
            $stmt->close();
        }
        
        // Mettre à jour le stock
        else if ($action === 'update_stock' && $_SESSION['role'] === 'admin') {
            $menu_id = $_POST['menu_id'];
            $new_stock = $_POST['stock'];
            $user_id = $_SESSION['user_id'];
            
            // Récupérer l'ancien stock
            $stmt = $conn->prepare("SELECT stock FROM menu WHERE id = ?");
            $stmt->bind_param("i", $menu_id);
            $stmt->execute();
            $item = $stmt->get_result()->fetch_assoc();
            $old_stock = $item['stock'];
            $stmt->close();
            
            // Mettre à jour
            $stmt = $conn->prepare("UPDATE menu SET stock = ? WHERE id = ?");
            $stmt->bind_param("ii", $new_stock, $menu_id);
            $stmt->execute();
            $stmt->close();
            
            // Enregistrer le mouvement
            $reason = "Ajustement manuel";
            $stmt = $conn->prepare("INSERT INTO stock_mouvements (menu_id, ancien_stock, nouveau_stock, raison, user_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iiiisi", $menu_id, $old_stock, $new_stock, $reason, $user_id);
            $stmt->execute();
            $stmt->close();
            
            $_SESSION['success'] = "Stock mis à jour !";
        }
    }
}

// Déterminer la page à afficher
$page = $_SESSION['page'] ?? 'auth';
if (isset($_GET['page'])) {
    $page = $_GET['page'];
}

// Si l'utilisateur est connecté, mettre à jour la page
if (!empty($_SESSION['user_id'])) {
    $_SESSION['page'] = $page;
} else if ($page !== 'auth') {
    $page = 'auth';
}

// Récupérer les données pour les statistiques
$stats = [
    'total_ventes' => 0,
    'nombre_commandes' => 0,
    'montant_total' => 0
];

if (isset($_SESSION['user_id'])) {
    $today = date('Y-m-d');
    
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM journal_vente WHERE DATE(date_vente) = ?");
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stats['nombre_commandes'] = $result['count'];
    $stmt->close();
    
    $stmt = $conn->prepare("SELECT SUM(montant) as total FROM journal_vente WHERE DATE(date_vente) = ?");
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stats['montant_total'] = $result['total'] ?? 0;
    $stmt->close();
}

// Récupérer les articles en rupture de stock
$articles_rupture = [];
if (isset($_SESSION['user_id'])) {
    $result = $conn->query("SELECT id, category, name, stock FROM menu WHERE stock <= min_stock ORDER BY stock ASC");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $articles_rupture[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ARIFIFA TOOD - Gestion Restaurant</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        /* ===== AUTH PAGE ===== */
        .auth-container {
            display: flex;
            height: 100vh;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .auth-box {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 450px;
            overflow: hidden;
        }

        .auth-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 30px 30px;
            text-align: center;
        }

        .auth-header h1 {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .auth-header p {
            opacity: 0.9;
            font-size: 14px;
        }

        .auth-tabs {
            display: flex;
            border-bottom: 2px solid #f0f0f0;
        }

        .auth-tab {
            flex: 1;
            padding: 15px;
            text-align: center;
            cursor: pointer;
            background: white;
            border: none;
            font-size: 16px;
            font-weight: 600;
            color: #999;
            transition: all 0.3s ease;
        }

        .auth-tab.active {
            color: #667eea;
            border-bottom: 3px solid #667eea;
        }

        .auth-form {
            display: none;
            padding: 30px;
        }

        .auth-form.active {
            display: block;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .btn {
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .alerts {
            margin-bottom: 20px;
        }

        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* ===== MAIN APP ===== */
        .app-container {
            display: flex;
            height: 100vh;
            background: #f5f7fa;
        }

        .sidebar {
            width: 280px;
            background: linear-gradient(180deg, #2c3e50 0%, #1a252f 100%);
            color: white;
            padding: 30px 0;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 0 20px 30px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }

        .sidebar-header h2 {
            font-size: 24px;
            margin-bottom: 10px;
        }

        .sidebar-header p {
            font-size: 12px;
            opacity: 0.8;
            color: #aaa;
        }

        .user-info {
            padding: 15px 20px;
            background: rgba(255, 255, 255, 0.05);
            margin: 0 10px 20px;
            border-radius: 8px;
            font-size: 13px;
        }

        .user-info .label {
            opacity: 0.7;
            font-size: 11px;
            text-transform: uppercase;
        }

        .user-info .value {
            font-weight: 600;
            margin-top: 5px;
        }

        .nav-menu {
            list-style: none;
        }

        .nav-item {
            margin: 0;
        }

        .nav-link {
            display: block;
            padding: 15px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }

        .nav-link:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-left-color: #667eea;
        }

        .nav-link.active {
            background: rgba(102, 126, 234, 0.2);
            color: white;
            border-left-color: #667eea;
        }

        .logout-btn {
            display: block;
            width: 90%;
            margin: 20px auto 0;
            padding: 12px;
            background: #e74c3c;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            background: #c0392b;
        }

        .main-content {
            flex: 1;
            overflow-y: auto;
            padding: 30px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: #2c3e50;
        }

        .page-subtitle {
            font-size: 14px;
            color: #7f8c8d;
            margin-top: 5px;
        }

        /* ===== ACCUEIL ===== */
        .welcome-section {
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .welcome-section h2 {
            font-size: 32px;
            color: #2c3e50;
            margin-bottom: 15px;
        }

        .welcome-section p {
            font-size: 16px;
            color: #7f8c8d;
            line-height: 1.6;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .stat-card.blue {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        .stat-card.green {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }

        .stat-card.orange {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-label {
            font-size: 14px;
            opacity: 0.9;
            margin-bottom: 10px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
        }

        .alerts-box {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
        }

        .alerts-box h3 {
            color: #856404;
            margin-bottom: 15px;
            font-size: 16px;
        }

        .alert-item {
            background: white;
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .alert-item:last-child {
            margin-bottom: 0;
        }

        .alert-item .product {
            font-weight: 600;
            color: #2c3e50;
        }

        .alert-item .stock {
            color: #e74c3c;
            font-weight: 600;
        }

        /* ===== MENU ===== */
        .section {
            background: white;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
        }

        .section-title {
            font-size: 20px;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .menu-card {
            background: #f9f9f9;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            padding: 20px;
            transition: all 0.3s ease;
        }

        .menu-card:hover {
            border-color: #667eea;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.2);
        }

        .menu-card-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .menu-card-title {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
        }

        .menu-card-price {
            font-size: 20px;
            font-weight: 700;
            color: #667eea;
        }

        .menu-card-stock {
            font-size: 12px;
            color: #7f8c8d;
            margin-top: 10px;
        }

        .menu-card-stock.critical {
            color: #e74c3c;
            font-weight: 600;
        }

        .quantity-input {
            width: 100%;
            padding: 8px;
            border: 1px solid #e0e0e0;
            border-radius: 6px;
            margin-top: 10px;
            font-size: 14px;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }

        .btn-small {
            flex: 1;
            padding: 8px 12px;
            font-size: 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-danger {
            background: #e74c3c;
            color: white;
        }

        .btn-danger:hover {
            background: #c0392b;
        }

        .btn-warning {
            background: #f39c12;
            color: white;
        }

        .btn-warning:hover {
            background: #d68910;
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
        }

        .btn-secondary:hover {
            background: #7f8c8d;
        }

        /* ===== FORM STYLES ===== */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .form-actions .btn {
            flex: 1;
        }

        /* ===== JOURNAL DE VENTE ===== */
        .journal-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .journal-table th {
            background: #f0f0f0;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #2c3e50;
            border-bottom: 2px solid #ddd;
        }

        .journal-table td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
        }

        .journal-table tr:hover {
            background: #f9f9f9;
        }

        .category-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .category-spaghetti {
            background: #ffeaa7;
            color: #d63031;
        }

        .category-cafe {
            background: #c7ecee;
            color: #00838f;
        }

        .category-boisson {
            background: #dfe6e9;
            color: #2d3436;
        }

        .category-eau {
            background: #a8edea;
            color: #2d3436;
        }

        .total-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
            font-size: 18px;
            font-weight: 700;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .totals-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .total-item {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            border: 2px solid #e0e0e0;
        }

        .total-item-label {
            font-size: 14px;
            color: #7f8c8d;
            margin-bottom: 10px;
        }

        .total-item-value {
            font-size: 28px;
            font-weight: 700;
            color: #667eea;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .app-container {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                max-height: 200px;
                overflow-x: auto;
                padding: 15px 0;
            }

            .nav-menu {
                display: flex;
                overflow-x: auto;
            }

            .nav-item {
                flex-shrink: 0;
            }

            .nav-link {
                padding: 15px 20px;
                white-space: nowrap;
            }

            .main-content {
                padding: 20px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .menu-grid {
                grid-template-columns: 1fr;
            }

            .journal-table {
                font-size: 12px;
            }

            .journal-table th,
            .journal-table td {
                padding: 10px;
            }
        }

        .success-message {
            color: #27ae60;
            font-weight: 600;
            margin-bottom: 20px;
        }

        /* ===== MODALES ===== */
        .modal {
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-content {
            background-color: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f0f0f0;
        }

        .modal-header h2 {
            margin: 0;
            font-size: 22px;
            color: #2c3e50;
        }

        .close {
            font-size: 28px;
            font-weight: bold;
            color: #aaa;
            cursor: pointer;
            background: none;
            border: none;
            padding: 0;
            margin: 0;
        }

        .close:hover {
            color: #000;
        }

        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #27ae60;
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            z-index: 2000;
            animation: slideIn 0.3s ease;
        }

        .toast.error {
            background: #e74c3c;
        }

        @keyframes slideIn {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
    </style>
</head>
<body>

<?php if ($page === 'auth'): ?>
    <!-- PAGE D'AUTHENTIFICATION -->
    <div class="auth-container">
        <div class="auth-box">
            <div class="auth-header">
                <h1>🍽️ ARIFIFA TOOD</h1>
                <p>Système de Gestion du Restaurant</p>
            </div>

            <div class="auth-tabs">
                <button class="auth-tab active" onclick="switchTab('login')">Connexion</button>
                <button class="auth-tab" onclick="switchTab('register')">Inscription</button>
            </div>

            <!-- FORMULAIRE DE CONNEXION -->
            <form class="auth-form active" id="login" method="POST">
                <input type="hidden" name="action" value="login">

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alerts">
                        <div class="alert alert-success"><?php echo htmlspecialchars($_SESSION['success']); ?></div>
                    </div>
                    <?php unset($_SESSION['success']); ?>
                <?php endif; ?>

                <?php if (isset($_SESSION['errors'])): ?>
                    <div class="alerts">
                        <?php foreach ($_SESSION['errors'] as $error): ?>
                            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php unset($_SESSION['errors']); ?>
                <?php endif; ?>

                <div class="form-group">
                    <label>Nom d'utilisateur</label>
                    <input type="text" name="username" required>
                </div>

                <div class="form-group">
                    <label>Mot de passe</label>
                    <input type="password" name="password" required>
                </div>

                <button type="submit" class="btn btn-primary">Se Connecter</button>
            </form>

            <!-- FORMULAIRE D'INSCRIPTION -->
            <form class="auth-form" id="register" method="POST">
                <input type="hidden" name="action" value="register">

                <?php if (isset($_SESSION['errors'])): ?>
                    <div class="alerts">
                        <?php foreach ($_SESSION['errors'] as $error): ?>
                            <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php unset($_SESSION['errors']); ?>
                <?php endif; ?>

                <div class="form-group">
                    <label>Nom d'utilisateur</label>
                    <input type="text" name="username" required>
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" required>
                </div>

                <div class="form-group">
                    <label>Rôle</label>
                    <select name="role" required>
                        <option value="">-- Sélectionner un rôle --</option>
                        <option value="caissier">Caissier</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Mot de passe</label>
                    <input type="password" name="password" required>
                </div>

                <div class="form-group">
                    <label>Confirmer le mot de passe</label>
                    <input type="password" name="confirm_password" required>
                </div>

                <button type="submit" class="btn btn-primary">S'inscrire</button>
            </form>
        </div>
    </div>

<?php else: ?>
    <!-- APPLICATION PRINCIPALE -->
    <div class="app-container">
        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2>🍽️ ARIFIFA</h2>
                <p>Gestion Restaurant</p>
            </div>

            <div class="user-info">
                <div class="label">Connecté en tant que</div>
                <div class="value"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <div class="label" style="margin-top: 8px;">Rôle</div>
                <div class="value" style="text-transform: capitalize;">
                    <?php echo ucfirst($_SESSION['role']); ?>
                </div>
            </div>

            <nav>
                <ul class="nav-menu">
                    <li class="nav-item">
                        <a href="?page=accueil" class="nav-link <?php echo $page === 'accueil' ? 'active' : ''; ?>">📊 Accueil</a>
                    </li>
                    <li class="nav-item">
                        <a href="?page=menu" class="nav-link <?php echo $page === 'menu' ? 'active' : ''; ?>">📋 Menu</a>
                    </li>
                    <li class="nav-item">
                        <a href="?page=commande" class="nav-link <?php echo $page === 'commande' ? 'active' : ''; ?>">🛒 Commande</a>
                    </li>
                    <li class="nav-item">
                        <a href="?page=journal" class="nav-link <?php echo $page === 'journal' ? 'active' : ''; ?>">📖 Journal Vente</a>
                    </li>
                    <li class="nav-item">
                        <a href="?page=stocks" class="nav-link <?php echo $page === 'stocks' ? 'active' : ''; ?>">📦 Stocks</a>
                    </li>
                    <li class="nav-item">
                        <a href="?page=stats" class="nav-link <?php echo $page === 'stats' ? 'active' : ''; ?>">📈 Statistiques</a>
                    </li>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                    <li class="nav-item">
                        <a href="?page=utilisateurs" class="nav-link <?php echo $page === 'utilisateurs' ? 'active' : ''; ?>">👥 Utilisateurs</a>
                    </li>
                    <?php endif; ?>
                </ul>
            </nav>

            <form method="POST">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="logout-btn">🚪 Déconnexion</button>
            </form>
        </aside>

        <!-- CONTENU PRINCIPAL -->
        <main class="main-content">
            <!-- PAGE ACCUEIL -->
            <?php if ($page === 'accueil'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">Bienvenue 👋</h1>
                        <p class="page-subtitle">Tableau de bord - <?php echo date('d/m/Y H:i'); ?></p>
                    </div>
                </div>

                <div class="welcome-section">
                    <h2>Bonjour <?php echo htmlspecialchars($_SESSION['username']); ?> !</h2>
                    <p>Bienvenue dans le système de gestion du restaurant ARIFIFA TOOD. Vous pouvez gérer vos commandes, consulter les statistiques et gérer votre inventaire depuis ce tableau de bord.</p>

                    <div class="stats-grid">
                        <div class="stat-card blue">
                            <div class="stat-label">📝 Commandes Aujourd'hui</div>
                            <div class="stat-value"><?php echo $stats['nombre_commandes']; ?></div>
                        </div>
                        <div class="stat-card green">
                            <div class="stat-label">💰 Chiffre d'Affaires</div>
                            <div class="stat-value"><?php echo number_format($stats['montant_total'], 0, ',', ' '); ?> F</div>
                        </div>
                        <div class="stat-card orange">
                            <div class="stat-label">⚠️ Articles Critiques</div>
                            <div class="stat-value"><?php echo count($articles_rupture); ?></div>
                        </div>
                    </div>

                    <?php if (!empty($articles_rupture)): ?>
                        <div class="alerts-box">
                            <h3>⚠️ Alerte Stock - Articles à Réapprovisionner</h3>
                            <?php foreach ($articles_rupture as $item): ?>
                                <div class="alert-item">
                                    <span class="product"><?php echo htmlspecialchars($item['name']); ?></span> 
                                    - <span class="stock">Stock: <?php echo $item['stock']; ?> unités</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            <!-- PAGE MENU -->
            <?php elseif ($page === 'menu'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">📋 Gestion du Menu</h1>
                        <p class="page-subtitle">Modifiez les articles et les prix</p>
                    </div>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                    <button class="btn btn-primary" onclick="openAddMenuModal()" style="width: auto; padding: 12px 30px;">➕ Ajouter un Article</button>
                    <?php endif; ?>
                </div>

                <div id="menu-container" style="display: grid; gap: 30px;">
                    <!-- Les articles seront chargés ici par JavaScript -->
                </div>

                <!-- MODAL AJOUTER ARTICLE -->
                <div id="addMenuModal" class="modal" style="display: none;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2>➕ Ajouter un Article</h2>
                            <span class="close" onclick="closeAddMenuModal()">&times;</span>
                        </div>
                        <form onsubmit="addMenuItem(event)">
                            <div class="form-group">
                                <label>Catégorie</label>
                                <select id="addMenuCategory" required>
                                    <option value="">-- Sélectionner --</option>
                                    <option value="Spaghetti">🍝 Spaghetti</option>
                                    <option value="Café">☕ Café</option>
                                    <option value="Boisson">🥤 Boisson</option>
                                    <option value="Eau">💧 Eau</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Nom du Plat</label>
                                <input type="text" id="addMenuName" required>
                            </div>
                            <div class="form-group">
                                <label>Prix (F)</label>
                                <input type="number" id="addMenuPrice" required min="1">
                            </div>
                            <div style="display: flex; gap: 10px; margin-top: 20px;">
                                <button type="submit" class="btn btn-primary" style="flex: 1;">Ajouter</button>
                                <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeAddMenuModal()">Annuler</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- MODAL MODIFIER ARTICLE -->
                <div id="editMenuModal" class="modal" style="display: none;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2>✏️ Modifier l'Article</h2>
                            <span class="close" onclick="closeEditMenuModal()">&times;</span>
                        </div>
                        <form onsubmit="updateMenuItem(event)">
                            <input type="hidden" id="editMenuId">
                            <div class="form-group">
                                <label>Nom du Plat</label>
                                <input type="text" id="editMenuName" required>
                            </div>
                            <div class="form-group">
                                <label>Prix (F)</label>
                                <input type="number" id="editMenuPrice" required min="1">
                            </div>
                            <div style="display: flex; gap: 10px; margin-top: 20px;">
                                <button type="submit" class="btn btn-primary" style="flex: 1;">Modifier</button>
                                <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeEditMenuModal()">Annuler</button>
                            </div>
                        </form>
                    </div>
                </div>

            <!-- PAGE COMMANDE -->
            <?php elseif ($page === 'commande'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">🛒 Nouvelle Commande</h1>
                        <p class="page-subtitle">Enregistrez une nouvelle commande</p>
                    </div>
                    <button class="btn btn-primary" onclick="validateCommande()" style="width: auto; padding: 12px 30px;">✓ Valider Commande</button>
                </div>

                <div id="commande-total-display" class="total-box" style="margin-bottom: 30px; display: none;">
                    <span>Sous-total: <span id="commande-subtotal">0</span> F | Total: <span id="commande-total">0</span> F</span>
                </div>

                <form id="commandeForm">
                    <div id="commande-container" style="display: grid; gap: 30px;">
                        <!-- Les articles seront chargés ici par JavaScript -->
                    </div>
                </form>

            <!-- PAGE JOURNAL DE VENTE -->
            <?php elseif ($page === 'journal'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">📖 Journal de Vente</h1>
                        <p class="page-subtitle">Historique des commandes enregistrées</p>
                    </div>
                </div>

                <?php
                $today = date('Y-m-d');
                $total_jour = 0;

                // Récupérer les commandes du jour
                $result = $conn->query("
                    SELECT c.*, u.username 
                    FROM commandes c 
                    JOIN users u ON c.user_id = u.id 
                    WHERE DATE(c.date_commande) = '$today' 
                    ORDER BY c.date_commande DESC
                ");

                $commandes = [];
                while ($row = $result->fetch_assoc()) {
                    $commandes[] = $row;
                    $total_jour += $row['total'];
                }
                ?>

                <div class="section">
                    <h3 class="section-title">Commandes du <?php echo date('d/m/Y'); ?></h3>

                    <?php if (!empty($commandes)): ?>
                        <table class="journal-table">
                            <thead>
                                <tr>
                                    <th>N° Cmd</th>
                                    <th>Heure</th>
                                    <th>Caissier</th>
                                    <th>Articles</th>
                                    <th>Sous-Total</th>
                                    <th>Total</th>
                                    <th>Statut</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($commandes as $cmd): ?>
                                    <tr>
                                        <td><strong>#<?php echo str_pad($cmd['id'], 4, '0', STR_PAD_LEFT); ?></strong></td>
                                        <td><?php echo date('H:i', strtotime($cmd['date_commande'])); ?></td>
                                        <td><?php echo htmlspecialchars($cmd['username']); ?></td>
                                        <td>
                                            <?php
                                            $details = $conn->query("
                                                SELECT dc.quantity, m.name 
                                                FROM details_commande dc 
                                                JOIN menu m ON dc.menu_id = m.id 
                                                WHERE dc.commande_id = {$cmd['id']}
                                            ");
                                            while ($detail = $details->fetch_assoc()) {
                                                echo $detail['quantity'] . 'x ' . htmlspecialchars($detail['name']) . '<br>';
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo number_format($cmd['subtotal'], 0, ',', ' '); ?> F</td>
                                        <td><strong><?php echo number_format($cmd['total'], 0, ',', ' '); ?> F</strong></td>
                                        <td>
                                            <span class="category-badge category-cafe" style="background: #d4edda; color: #155724;">
                                                <?php echo ucfirst($cmd['statut']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="totals-summary">
                            <div class="total-item">
                                <div class="total-item-label">Nombre de Commandes</div>
                                <div class="total-item-value"><?php echo count($commandes); ?></div>
                            </div>
                            <div class="total-item">
                                <div class="total-item-label">Montant Total du Jour</div>
                                <div class="total-item-value"><?php echo number_format($total_jour, 0, ',', ' '); ?> F</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <p style="text-align: center; padding: 40px; color: #7f8c8d;">Aucune commande pour aujourd'hui</p>
                    <?php endif; ?>
                </div>

            <!-- PAGE STOCKS -->
            <?php elseif ($page === 'stocks'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">📦 Gestion des Stocks</h1>
                        <p class="page-subtitle">Contrôlez votre inventaire</p>
                    </div>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                    <button class="btn btn-primary" onclick="openAddStockModal()" style="width: auto; padding: 12px 30px;">➕ Ajouter un Article</button>
                    <?php endif; ?>
                </div>

                <div id="stock-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px;">
                    <!-- Les articles seront chargés ici par JavaScript -->
                </div>

                <!-- MODAL AJOUTER ARTICLE STOCK -->
                <div id="addStockModal" class="modal" style="display: none;">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2>➕ Ajouter un Article</h2>
                            <span class="close" onclick="closeAddStockModal()">&times;</span>
                        </div>
                        <form onsubmit="addStockItem(event)">
                            <div class="form-group">
                                <label>Catégorie</label>
                                <select id="addStockCategory" required>
                                    <option value="">-- Sélectionner --</option>
                                    <option value="Spaghetti">🍝 Spaghetti</option>
                                    <option value="Café">☕ Café</option>
                                    <option value="Boisson">🥤 Boisson</option>
                                    <option value="Eau">💧 Eau</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Nom du Produit</label>
                                <input type="text" id="addStockName" required>
                            </div>
                            <div class="form-group">
                                <label>Prix (F)</label>
                                <input type="number" id="addStockPrice" required min="1">
                            </div>
                            <div class="form-group">
                                <label>Stock Initial</label>
                                <input type="number" id="addStockQty" value="100" required min="1">
                            </div>
                            <div style="display: flex; gap: 10px; margin-top: 20px;">
                                <button type="submit" class="btn btn-primary" style="flex: 1;">Ajouter</button>
                                <button type="button" class="btn btn-secondary" style="flex: 1;" onclick="closeAddStockModal()">Annuler</button>
                            </div>
                        </form>
                    </div>
                </div>

            <!-- PAGE STATISTIQUES -->
            <?php elseif ($page === 'stats'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">📈 Statistiques</h1>
                        <p class="page-subtitle">Analyse des ventes</p>
                    </div>
                </div>

                <?php
                $today = date('Y-m-d');

                // Stats du jour
                $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(total) as total FROM commandes WHERE DATE(date_commande) = ?");
                $stmt->bind_param("s", $today);
                $stmt->execute();
                $daily = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                // Stats du mois
                $month = date('Y-m');
                $stmt = $conn->prepare("SELECT COUNT(*) as count, SUM(total) as total FROM commandes WHERE DATE_FORMAT(date_commande, '%Y-%m') = ?");
                $stmt->bind_param("s", $month);
                $stmt->execute();
                $monthly = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                // Stats par catégorie (aujourd'hui)
                $result = $conn->query("
                    SELECT m.category, COUNT(*) as count, SUM(dc.quantity * dc.price) as total
                    FROM details_commande dc
                    JOIN menu m ON dc.menu_id = m.id
                    JOIN commandes c ON dc.commande_id = c.id
                    WHERE DATE(c.date_commande) = '$today'
                    GROUP BY m.category
                ");
                ?>

                <div class="stats-grid">
                    <div class="stat-card blue">
                        <div class="stat-label">📝 Commandes du Jour</div>
                        <div class="stat-value"><?php echo $daily['count'] ?? 0; ?></div>
                    </div>
                    <div class="stat-card green">
                        <div class="stat-label">💰 CA du Jour</div>
                        <div class="stat-value"><?php echo number_format($daily['total'] ?? 0, 0, ',', ' '); ?> F</div>
                    </div>
                    <div class="stat-card orange">
                        <div class="stat-label">📊 CA du Mois</div>
                        <div class="stat-value"><?php echo number_format($monthly['total'] ?? 0, 0, ',', ' '); ?> F</div>
                    </div>
                </div>

                <div class="section">
                    <h3 class="section-title">🍝 Ventes par Catégorie (Aujourd'hui)</h3>

                    <table class="journal-table">
                        <thead>
                            <tr>
                                <th>Catégorie</th>
                                <th>Nombre d'Articles Vendus</th>
                                <th>Montant</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total_cat = 0;
                            while ($cat = $result->fetch_assoc()):
                                $total_cat += $cat['total'];
                            ?>
                                <tr>
                                    <td>
                                        <?php
                                        $icons = ['Spaghetti' => '🍝', 'Café' => '☕', 'Boisson' => '🥤', 'Eau' => '💧'];
                                        echo $icons[$cat['category']] . ' ' . htmlspecialchars($cat['category']);
                                        ?>
                                    </td>
                                    <td><?php echo $cat['count']; ?></td>
                                    <td><?php echo number_format($cat['total'], 0, ',', ' '); ?> F</td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

            <!-- PAGE UTILISATEURS (ADMIN) -->
            <?php elseif ($page === 'utilisateurs' && $_SESSION['role'] === 'admin'): ?>
                <div class="page-header">
                    <div>
                        <h1 class="page-title">👥 Gestion des Utilisateurs</h1>
                        <p class="page-subtitle">Administrateurs et Caissiers</p>
                    </div>
                </div>

                <?php
                $result = $conn->query("SELECT * FROM users ORDER BY created_at DESC");
                ?>

                <div class="section">
                    <h3 class="section-title">Liste des Utilisateurs</h3>

                    <table class="journal-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nom d'utilisateur</th>
                                <th>Email</th>
                                <th>Rôle</th>
                                <th>Date d'inscription</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($user = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo $user['id']; ?></td>
                                    <td><?php echo htmlspecialchars($user['username']); ?></td>
                                    <td><?php echo htmlspecialchars($user['email']); ?></td>
                                    <td>
                                        <span class="category-badge" style="background: <?php echo $user['role'] === 'admin' ? '#cfe2ff' : '#d4edda'; ?>; color: <?php echo $user['role'] === 'admin' ? '#084298' : '#155724'; ?>;">
                                            <?php echo ucfirst($user['role']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($user['created_at'])); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

            <?php endif; ?>
        </main>
    </div>

<?php endif; ?>

<script>
    // ===== FONCTIONS UTILITAIRES =====
    function showToast(message, isError = false) {
        const toast = document.createElement('div');
        toast.className = 'toast' + (isError ? ' error' : '');
        toast.textContent = message;
        document.body.appendChild(toast);
        
        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }

    function formatNumber(num) {
        return new Intl.NumberFormat('fr-FR').format(num);
    }

    // ===== GESTION DU MENU =====
    function loadMenuItems() {
        const page = new URLSearchParams(window.location.search).get('page');
        if (page !== 'menu') return;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=get_menu_items'
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            
            const container = document.getElementById('menu-container');
            if (!container) return;

            const categories = ['Spaghetti', 'Café', 'Boisson', 'Eau'];
            const icons = { 'Spaghetti': '🍝', 'Café': '☕', 'Boisson': '🥤', 'Eau': '💧' };

            container.innerHTML = '';

            categories.forEach(cat => {
                const items = data.items.filter(i => i.category === cat);
                if (items.length === 0) return;

                const section = document.createElement('div');
                section.className = 'section';

                let html = `<h3 class="section-title">${icons[cat]} ${cat}</h3>`;
                html += '<div class="menu-grid">';

                items.forEach(item => {
                    const statusClass = item.stock <= item.min_stock ? 'critical' : '';
                    html += `
                        <div class="menu-card" data-id="${item.id}">
                            <div class="menu-card-header">
                                <div class="menu-card-title">${item.name}</div>
                                <div class="menu-card-price">${formatNumber(item.price)} F</div>
                            </div>
                            <div class="menu-card-stock ${statusClass}">
                                Stock: ${item.stock} unités
                            </div>
                            <div class="action-buttons">
                                <button type="button" class="btn-small btn-warning" onclick="openEditMenuModal(${item.id}, '${item.name}', ${item.price})">✏️ Modifier</button>
                                <button type="button" class="btn-small btn-danger" onclick="deleteMenuItem(${item.id})">🗑️ Supprimer</button>
                            </div>
                        </div>
                    `;
                });

                html += '</div>';
                section.innerHTML = html;
                container.appendChild(section);
            });
        });
    }

    function openAddMenuModal() {
        document.getElementById('addMenuModal').style.display = 'flex';
    }

    function closeAddMenuModal() {
        document.getElementById('addMenuModal').style.display = 'none';
    }

    function addMenuItem(e) {
        e.preventDefault();
        const category = document.getElementById('addMenuCategory').value;
        const name = document.getElementById('addMenuName').value;
        const price = document.getElementById('addMenuPrice').value;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=add_menu_item&category=${encodeURIComponent(category)}&name=${encodeURIComponent(name)}&price=${price}`
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Article ajouté avec succès');
                closeAddMenuModal();
                document.getElementById('addMenuCategory').value = '';
                document.getElementById('addMenuName').value = '';
                document.getElementById('addMenuPrice').value = '';
                loadMenuItems();
                loadCommandeItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    function openEditMenuModal(id, name, price) {
        document.getElementById('editMenuId').value = id;
        document.getElementById('editMenuName').value = name;
        document.getElementById('editMenuPrice').value = price;
        document.getElementById('editMenuModal').style.display = 'flex';
    }

    function closeEditMenuModal() {
        document.getElementById('editMenuModal').style.display = 'none';
    }

    function updateMenuItem(e) {
        e.preventDefault();
        const id = document.getElementById('editMenuId').value;
        const name = document.getElementById('editMenuName').value;
        const price = document.getElementById('editMenuPrice').value;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=update_menu_item&menu_id=${id}&name=${encodeURIComponent(name)}&price=${price}`
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Article modifié avec succès');
                closeEditMenuModal();
                loadMenuItems();
                loadCommandeItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    function deleteMenuItem(id) {
        if (!confirm('Êtes-vous sûr de vouloir supprimer cet article ?')) return;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=delete_menu_item&menu_id=${id}`
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Article supprimé avec succès');
                loadMenuItems();
                loadCommandeItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    // ===== GESTION DES COMMANDES =====
    function loadCommandeItems() {
        const page = new URLSearchParams(window.location.search).get('page');
        if (page !== 'commande') return;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=get_menu_items'
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            
            const container = document.getElementById('commande-container');
            if (!container) return;

            const categories = ['Spaghetti', 'Café', 'Boisson', 'Eau'];
            const icons = { 'Spaghetti': '🍝', 'Café': '☕', 'Boisson': '🥤', 'Eau': '💧' };

            container.innerHTML = '';

            categories.forEach(cat => {
                const items = data.items.filter(i => i.category === cat);
                if (items.length === 0) return;

                const section = document.createElement('div');
                section.className = 'section';

                let html = `<h3 class="section-title">${icons[cat]} ${cat}</h3>`;
                html += '<div class="menu-grid">';

                items.forEach(item => {
                    const statusClass = item.stock <= item.min_stock ? 'critical' : '';
                    html += `
                        <div class="menu-card">
                            <div class="menu-card-header">
                                <div class="menu-card-title">${item.name}</div>
                                <div class="menu-card-price">${formatNumber(item.price)} F</div>
                            </div>
                            <div class="menu-card-stock ${statusClass}">
                                Stock: ${item.stock} unités
                            </div>
                            <input type="number" name="qty_${item.id}" value="0" min="0" max="${item.stock}" class="quantity-input commande-qty" data-id="${item.id}" data-price="${item.price}" placeholder="Quantité" onchange="calculateCommandeTotal()">
                            <button type="button" class="btn btn-danger" style="width: 100%; margin-top: 10px; padding: 8px;" onclick="clearQuantity(${item.id})">🗑️ Supprimer</button>
                        </div>
                    `;
                });

                html += '</div>';
                section.innerHTML = html;
                container.appendChild(section);
            });

            calculateCommandeTotal();
        });
    }

    function clearQuantity(id) {
        const input = document.querySelector(`input[name="qty_${id}"]`);
        if (input) {
            input.value = '0';
            calculateCommandeTotal();
        }
    }

    function calculateCommandeTotal() {
        const inputs = document.querySelectorAll('.commande-qty');
        let subtotal = 0;

        inputs.forEach(input => {
            const qty = parseInt(input.value) || 0;
            const price = parseInt(input.dataset.price) || 0;
            subtotal += qty * price;
        });

        const display = document.getElementById('commande-total-display');
        if (subtotal > 0) {
            display.style.display = 'flex';
            document.getElementById('commande-subtotal').textContent = formatNumber(subtotal);
            document.getElementById('commande-total').textContent = formatNumber(subtotal);
        } else {
            display.style.display = 'none';
        }
    }

    function validateCommande() {
        const inputs = document.querySelectorAll('.commande-qty');
        const items = {};
        let hasItems = false;

        inputs.forEach(input => {
            const qty = parseInt(input.value) || 0;
            if (qty > 0) {
                items[input.dataset.id] = qty;
                hasItems = true;
            }
        });

        if (!hasItems) {
            showToast('Veuillez sélectionner au moins un article', true);
            return;
        }

        const formData = new FormData();
        formData.append('action', 'add_commande');
        Object.entries(items).forEach(([id, qty]) => {
            formData.append(`items[${id}]`, qty);
        });

        fetch('api.php', {
            method: 'POST',
            body: new URLSearchParams(formData)
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Commande validée avec succès ! Total: ' + formatNumber(data.total) + ' F');
                inputs.forEach(input => input.value = '0');
                calculateCommandeTotal();
                loadCommandeItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    // ===== GESTION DES STOCKS =====
    function loadStockItems() {
        const page = new URLSearchParams(window.location.search).get('page');
        if (page !== 'stocks') return;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'action=get_stocks'
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            
            const container = document.getElementById('stock-container');
            if (!container) return;

            container.innerHTML = '';

            data.items.forEach(item => {
                let statusBg = '#d4edda';
                let statusColor = '#155724';
                let statusText = '✓ OK';

                if (item.stock <= item.min_stock) {
                    statusBg = '#f8d7da';
                    statusColor = '#721c24';
                    statusText = '⚠️ CRITIQUE';
                } else if (item.stock < 20) {
                    statusBg = '#fff3cd';
                    statusColor = '#856404';
                    statusText = '⚡ BAS';
                }

                const card = document.createElement('div');
                card.style.cssText = 'background: #f9f9f9; padding: 15px; border-radius: 10px; border: 2px solid #e0e0e0;';
                card.innerHTML = `
                    <div style="font-weight: 600; margin-bottom: 5px; color: #2c3e50;">${item.name}</div>
                    <div style="font-size: 12px; color: #7f8c8d; margin-bottom: 10px;">
                        Catégorie: ${item.category} | Prix: ${formatNumber(item.price)} F
                    </div>
                    <div style="display: flex; gap: 10px; margin-bottom: 10px; align-items: center;">
                        <input type="number" value="${item.stock}" min="0" style="flex: 1; padding: 8px; border: 1px solid #e0e0e0; border-radius: 6px;" data-id="${item.id}" class="stock-input">
                        <button type="button" class="btn-small btn-warning" style="padding: 8px 15px;" onclick="updateStock(${item.id})">Maj</button>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <span style="flex: 1; padding: 8px; background: white; border-radius: 6px; border: 1px solid #e0e0e0; text-align: center; font-size: 12px;">
                            Stock: <strong>${item.stock}</strong>
                        </span>
                        <span style="flex: 1; padding: 8px; background: white; border-radius: 6px; border: 1px solid #e0e0e0; text-align: center; font-size: 12px;">
                            Min: <strong>${item.min_stock}</strong>
                        </span>
                        <span style="flex: 1; padding: 8px; background: ${statusBg}; color: ${statusColor}; border-radius: 6px; text-align: center; font-weight: 600; font-size: 11px;">
                            ${statusText}
                        </span>
                    </div>
                `;
                container.appendChild(card);
            });
        });
    }

    function updateStock(id) {
        const input = document.querySelector(`.stock-input[data-id="${id}"]`);
        if (!input) return;

        const newStock = parseInt(input.value);
        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=update_stock&menu_id=${id}&stock=${newStock}`
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Stock mis à jour');
                loadStockItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    function openAddStockModal() {
        document.getElementById('addStockModal').style.display = 'flex';
    }

    function closeAddStockModal() {
        document.getElementById('addStockModal').style.display = 'none';
    }

    function addStockItem(e) {
        e.preventDefault();
        const category = document.getElementById('addStockCategory').value;
        const name = document.getElementById('addStockName').value;
        const price = document.getElementById('addStockPrice').value;
        const stock = document.getElementById('addStockQty').value;

        fetch('api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=add_menu_item&category=${encodeURIComponent(category)}&name=${encodeURIComponent(name)}&price=${price}`
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showToast('✓ Article ajouté avec succès');
                closeAddStockModal();
                document.getElementById('addStockCategory').value = '';
                document.getElementById('addStockName').value = '';
                document.getElementById('addStockPrice').value = '';
                document.getElementById('addStockQty').value = '100';
                loadStockItems();
            } else {
                showToast(data.message, true);
            }
        });
    }

    // ===== INITIALISATION =====
    document.addEventListener('DOMContentLoaded', function() {
        const page = new URLSearchParams(window.location.search).get('page');
        
        if (page === 'menu') loadMenuItems();
        if (page === 'commande') loadCommandeItems();
        if (page === 'stocks') loadStockItems();
        
        // Fermer les modales en cliquant en dehors
        document.addEventListener('click', function(e) {
            const addMenuModal = document.getElementById('addMenuModal');
            const editMenuModal = document.getElementById('editMenuModal');
            const addStockModal = document.getElementById('addStockModal');

            if (e.target === addMenuModal) closeAddMenuModal();
            if (e.target === editMenuModal) closeEditMenuModal();
            if (e.target === addStockModal) closeAddStockModal();
        });
    });

    // Basculer entre les onglets d'authentification
    function switchTab(tab) {
        document.querySelectorAll('.auth-form').forEach(f => f.classList.remove('active'));
        document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
        document.getElementById(tab).classList.add('active');
        event.target.classList.add('active');
    }
</script>

</body>
</html>
