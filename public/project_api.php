<?php
/**
 * project_api.php — Create / rename / delete projects
 */
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['error'=>'Method not allowed'],405);
$userId = requireAuth($auth);
if (!$auth->validateCsrf($_POST['csrf_token'] ?? '')) jsonResponse(['error'=>'Invalid CSRF'],403);

$action = $_POST['action'] ?? '';

if ($action === 'create_project') {
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? 'image';
    $desc = trim($_POST['description'] ?? '');
    $brandKitId = (int)($_POST['brand_kit_id'] ?? 0);
    if (!$name) jsonResponse(['error'=>'Name is required'],400);
    if (!in_array($type,['image','video'],true)) jsonResponse(['error'=>'Invalid type'],400);
    
    $brandKitId = $brandKitId > 0 ? $brandKitId : null;
    $db->execute(
        'INSERT INTO projects (user_id,name,type,description,brand_kit_id) VALUES(:u,:n,:t,:d,:b)',
        [':u'=>$userId,':n'=>$name,':t'=>$type,':d'=>$desc?:null, ':b'=>$brandKitId]
    );
    jsonResponse(['id'=>$db->lastInsertId(),'name'=>$name,'type'=>$type]);

} elseif ($action === 'delete_project') {
    $id = (int)($_POST['project_id']??0);
    $db->execute('DELETE FROM projects WHERE id=:id AND user_id=:u',[':id'=>$id,':u'=>$userId]);
    jsonResponse(['ok'=>true]);

} elseif ($action === 'rename_project') {
    $id   = (int)($_POST['project_id']??0);
    $name = trim($_POST['name']??'');
    if (!$name) jsonResponse(['error'=>'Name required'],400);
    $db->execute('UPDATE projects SET name=:n,updated_at=datetime("now") WHERE id=:id AND user_id=:u',
        [':n'=>$name,':id'=>$id,':u'=>$userId]);
    jsonResponse(['ok'=>true]);

} else {
    jsonResponse(['error'=>'Unknown action'],400);
}
