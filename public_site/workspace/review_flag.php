<?php
// Fail closed before installation, throughout partial installation and after rollback.
function review_enabled(PDO $db): bool
{
    try {
        return (bool)$db->query('SELECT enabled FROM review_settings WHERE id=1 AND schema_version=2 AND ready=1')->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

// Installed and consistent, whether or not members may use it yet. Lets admins
// prepare experts before release.
function review_ready(PDO $db): bool
{
    try {
        return (bool)$db->query('SELECT ready FROM review_settings WHERE id=1 AND schema_version=2')->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}
