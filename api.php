<?php
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    die(json_encode(['success' => false, 'message' => 'Non authentifié']));
}

$action = $_POST['action'] ?? '';

// ===== GESTION DU MENU =====

// Ajouter un article au menu
if ($action === 'add_menu_item') {
    if ($_SESSION['role'] !== 'admin') {
        die(json_encode(['success' => false, 'message' => 'Accès refusé']));
    }

    $category = trim($_POST['category'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $price = intval($_POST['price'] ?? 0);

    if (empty($category) || empty($name) || $price <= 0) {
        die(json_encode(['success' => false, 'message' => 'Données invalides']));
    }

    $stmt = $conn->prepare("INSERT INTO menu (category, name, price, stock, min_stock) VALUES (?, ?, ?, 100, 10)");
    $stmt->bind_param("ssi", $category, $name, $price);

    if ($stmt->execute()) {
        $id = $conn->insert_id;
        echo json_encode([
            'success' => true,
            'message' => 'Article ajouté avec succès',
            'item' => [
                'id' => $id,
                'category' => $category,
                'name' => $name,
                'price' => $price,
                'stock' => 100,
                'min_stock' => 10
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de l\'ajout']);
    }
    $stmt->close();
}

// Modifier un article du menu
else if ($action === 'update_menu_item') {
    if ($_SESSION['role'] !== 'admin') {
        die(json_encode(['success' => false, 'message' => 'Accès refusé']));
    }

    $menu_id = intval($_POST['menu_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $price = intval($_POST['price'] ?? 0);

    if ($menu_id <= 0 || empty($name) || $price <= 0) {
        die(json_encode(['success' => false, 'message' => 'Données invalides']));
    }

    $stmt = $conn->prepare("UPDATE menu SET name = ?, price = ? WHERE id = ?");
    $stmt->bind_param("sii", $name, $price, $menu_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Article modifié avec succès']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la modification']);
    }
    $stmt->close();
}

// Supprimer un article du menu
else if ($action === 'delete_menu_item') {
    if ($_SESSION['role'] !== 'admin') {
        die(json_encode(['success' => false, 'message' => 'Accès refusé']));
    }

    $menu_id = intval($_POST['menu_id'] ?? 0);

    if ($menu_id <= 0) {
        die(json_encode(['success' => false, 'message' => 'ID invalide']));
    }

    $stmt = $conn->prepare("DELETE FROM menu WHERE id = ?");
    $stmt->bind_param("i", $menu_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Article supprimé avec succès']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Erreur lors de la suppression']);
    }
    $stmt->close();
}

// Récupérer tous les articles du menu
else if ($action === 'get_menu_items') {
    $category = $_GET['category'] ?? '';

    if (!empty($category)) {
        $stmt = $conn->prepare("SELECT * FROM menu WHERE category = ? ORDER BY name");
        $stmt->bind_param("s", $category);
    } else {
        $stmt = $conn->prepare("SELECT * FROM menu ORDER BY category, name");
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $items = [];

    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }

    echo json_encode(['success' => true, 'items' => $items]);
    $stmt->close();
}

// ===== GESTION DU STOCK =====

// Mettre à jour le stock
else if ($action === 'update_stock') {
    if ($_SESSION['role'] !== 'admin') {
        die(json_encode(['success' => false, 'message' => 'Accès refusé']));
    }

    $menu_id = intval($_POST['menu_id'] ?? 0);
    $new_stock = intval($_POST['stock'] ?? 0);
    $user_id = $_SESSION['user_id'];

    if ($menu_id <= 0 || $new_stock < 0) {
        die(json_encode(['success' => false, 'message' => 'Données invalides']));
    }

    // Récupérer l'ancien stock
    $stmt = $conn->prepare("SELECT stock FROM menu WHERE id = ?");
    $stmt->bind_param("i", $menu_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$item) {
        die(json_encode(['success' => false, 'message' => 'Article non trouvé']));
    }

    $old_stock = $item['stock'];

    // Mettre à jour le stock
    $stmt = $conn->prepare("UPDATE menu SET stock = ? WHERE id = ?");
    $stmt->bind_param("ii", $new_stock, $menu_id);
    $stmt->execute();
    $stmt->close();

    // Enregistrer le mouvement de stock
    $reason = "Ajustement manuel";
    $stmt = $conn->prepare("INSERT INTO stock_mouvements (menu_id, ancien_stock, nouveau_stock, raison, user_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("iissi", $menu_id, $old_stock, $new_stock, $reason, $user_id);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true, 'message' => 'Stock mis à jour']);
}

// Récupérer les stocks
else if ($action === 'get_stocks') {
    $result = $conn->query("SELECT * FROM menu ORDER BY category, stock ASC");
    $items = [];

    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }

    echo json_encode(['success' => true, 'items' => $items]);
}

// ===== GESTION DES COMMANDES =====

// Ajouter une commande
else if ($action === 'add_commande') {
    $items = $_POST['items'] ?? [];
    $user_id = $_SESSION['user_id'];

    if (empty($items)) {
        die(json_encode(['success' => false, 'message' => 'Aucun article dans la commande']));
    }

    $total = 0;
    $subtotal = 0;
    $commande_details = [];

    // Créer la commande
    $stmt = $conn->prepare("INSERT INTO commandes (user_id, subtotal, total) VALUES (?, 0, 0)");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $commande_id = $conn->insert_id;
    $stmt->close();

    // Ajouter les détails et vérifier les stocks
    foreach ($items as $menu_id => $qty) {
        $menu_id = intval($menu_id);
        $qty = intval($qty);

        if ($qty <= 0) continue;

        // Récupérer l'article
        $stmt = $conn->prepare("SELECT price, stock FROM menu WHERE id = ?");
        $stmt->bind_param("i", $menu_id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$item) {
            die(json_encode(['success' => false, 'message' => 'Article non trouvé']));
        }

        if ($item['stock'] < $qty) {
            die(json_encode(['success' => false, 'message' => 'Stock insuffisant pour cet article']));
        }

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
        $reason = "Vente - Commande #" . str_pad($commande_id, 4, '0', STR_PAD_LEFT);
        $stmt = $conn->prepare("INSERT INTO stock_mouvements (menu_id, ancien_stock, nouveau_stock, raison, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iissi", $menu_id, $item['stock'], $new_stock, $reason, $user_id);
        $stmt->execute();
        $stmt->close();

        $commande_details[] = [
            'menu_id' => $menu_id,
            'quantity' => $qty,
            'price' => $price,
            'total' => $item_total
        ];
    }

    // Mettre à jour les totaux
    $stmt = $conn->prepare("UPDATE commandes SET subtotal = ?, total = ?, statut = 'complétée' WHERE id = ?");
    $stmt->bind_param("iii", $subtotal, $total, $commande_id);
    $stmt->execute();
    $stmt->close();

    // Enregistrer dans le journal de vente
    $stmt = $conn->prepare("INSERT INTO journal_vente (commande_id, user_id, montant) VALUES (?, ?, ?)");
    $stmt->bind_param("iii", $commande_id, $user_id, $total);
    $stmt->execute();
    $stmt->close();

    echo json_encode([
        'success' => true,
        'message' => 'Commande enregistrée avec succès',
        'commande_id' => $commande_id,
        'total' => $total,
        'subtotal' => $subtotal
    ]);
}

// Récupérer les articles en rupture de stock
else if ($action === 'get_critical_stocks') {
    $result = $conn->query("SELECT id, category, name, stock, min_stock FROM menu WHERE stock <= min_stock ORDER BY stock ASC");
    $items = [];

    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }

    echo json_encode(['success' => true, 'items' => $items, 'count' => count($items)]);
}

// Supprimer une commande
else if ($action === 'delete_commande') {
    if ($_SESSION['role'] !== 'admin') {
        die(json_encode(['success' => false, 'message' => 'Accès refusé']));
    }

    $commande_id = intval($_POST['commande_id'] ?? 0);

    if ($commande_id <= 0) {
        die(json_encode(['success' => false, 'message' => 'ID invalide']));
    }

    // Récupérer les détails pour restaurer le stock
    $result = $conn->query("SELECT menu_id, quantity FROM details_commande WHERE commande_id = $commande_id");
    $user_id = $_SESSION['user_id'];

    while ($detail = $result->fetch_assoc()) {
        $menu_id = $detail['menu_id'];
        $qty = $detail['quantity'];

        // Récupérer le stock actuel
        $stmt = $conn->prepare("SELECT stock FROM menu WHERE id = ?");
        $stmt->bind_param("i", $menu_id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $old_stock = $item['stock'];
        $new_stock = $old_stock + $qty;

        // Restaurer le stock
        $stmt = $conn->prepare("UPDATE menu SET stock = ? WHERE id = ?");
        $stmt->bind_param("ii", $new_stock, $menu_id);
        $stmt->execute();
        $stmt->close();

        // Enregistrer le mouvement
        $reason = "Annulation commande #" . str_pad($commande_id, 4, '0', STR_PAD_LEFT);
        $stmt = $conn->prepare("INSERT INTO stock_mouvements (menu_id, ancien_stock, nouveau_stock, raison, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iissi", $menu_id, $old_stock, $new_stock, $reason, $user_id);
        $stmt->execute();
        $stmt->close();
    }

    // Supprimer la commande
    $stmt = $conn->prepare("DELETE FROM commandes WHERE id = ?");
    $stmt->bind_param("i", $commande_id);
    $stmt->execute();
    $stmt->close();

    // Supprimer du journal de vente
    $stmt = $conn->prepare("DELETE FROM journal_vente WHERE commande_id = ?");
    $stmt->bind_param("i", $commande_id);
    $stmt->execute();
    $stmt->close();

    echo json_encode(['success' => true, 'message' => 'Commande supprimée et stock restauré']);
}

else {
    echo json_encode(['success' => false, 'message' => 'Action non reconnue']);
}
?>
