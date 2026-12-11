<?php
// app/Controllers/FileManagerController.php

require_once __DIR__ . '/../Core/Workspace.php';

class FileManagerController {

    public function index(): void {
        if (!isset($_SESSION['user_id'])) {
            header('Location: /login');
            exit;
        }
        Workspace::requirePermission('filemanager_read');
        require_once __DIR__ . '/../Views/filemanager/index.php';
    }

    // Standalone method for the iframe content
    public function standalone(): void {
        if (!isset($_SESSION['user_id'])) {
            exit;
        }
        Workspace::requirePermission('filemanager_read');
        require_once __DIR__ . '/../Views/filemanager/standalone.php';
    }
}
