<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require APP_DIR . '/controllers.php';
require APP_DIR . '/api.php';
require APP_DIR . '/public_api.php';
require APP_DIR . '/mcp.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && str_ends_with($path, '/')) {
    redirect(rtrim($path, '/') . (isset($_SERVER['QUERY_STRING']) && $_SERVER['QUERY_STRING'] !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''), 301);
}

$routes = [
    ['GET',  '#^/$#',                         'page_home'],
    ['GET',  '#^/search$#',                   'page_search'],
    ['GET',  '#^/fix/(\d+)(?:-([a-z0-9-]*))?$#', 'page_fix'],
    ['GET',  '#^/tags$#',                     'page_tags'],
    ['GET',  '#^/tag/([a-z0-9-]+)$#',         'page_tag'],
    ['GET',  '#^/about$#',                    'page_about'],
    ['GET',  '#^/sitemap\.xml$#',             'page_sitemap'],
    ['GET',  '#^/robots\.txt$#',              'page_robots'],

    ['GET',  '#^/login$#',                    'page_login'],
    ['POST', '#^/login$#',                    'do_login'],
    ['POST', '#^/logout$#',                   'do_logout'],
    ['GET',  '#^/signup$#',                   'page_signup'],
    ['POST', '#^/signup$#',                   'do_signup'],

    ['GET',  '#^/submit$#',                   'page_submit'],
    ['POST', '#^/submit$#',                   'do_submit'],
    ['POST', '#^/submit/import$#',            'do_ai_import'],
    ['GET',  '#^/submit/import/(\d+)$#',      'page_ai_import'],
    ['GET',  '#^/submit/import/(\d+)/status$#', 'ai_import_status'],
    ['POST', '#^/submit/import/(\d+)/run$#',  'do_ai_import_run'],
    ['GET',  '#^/fix/(\d+)/edit$#',           'page_edit'],
    ['POST', '#^/fix/(\d+)/edit$#',           'do_edit'],
    ['POST', '#^/fix/(\d+)/delete$#',         'do_delete'],
    ['POST', '#^/fix/(\d+)/status$#',         'do_set_status'],
    ['GET',  '#^/fix/(\d+)/report$#',         'page_report'],
    ['GET',  '#^/fix/(\d+)/code/(\d+)(?:/[A-Za-z0-9._-]*)?$#', 'do_code_download'],
    ['POST', '#^/fix/(\d+)/report$#',         'do_report'],
    ['POST', '#^/fix/(\d+)/worked$#',         'do_worked'],
    ['POST', '#^/fix/(\d+)/comments$#',       'do_comment'],
    ['POST', '#^/fix/(\d+)/comments/(\d+)/edit$#',   'do_comment_edit'],
    ['POST', '#^/fix/(\d+)/comments/(\d+)/delete$#', 'do_comment_delete'],
    ['GET',  '#^/fix/(\d+)/history$#',        'page_fix_history'],
    ['GET',  '#^/fix/(\d+)/history/(\d+)$#',  'page_fix_revision'],
    ['POST', '#^/fix/(\d+)/history/(\d+)/restore$#', 'do_fix_restore'],
    ['POST', '#^/fix/(\d+)/history/(\d+)/purge$#',   'do_fix_revision_purge'],
    ['GET',  '#^/contributors$#',             'page_contributors'],
    ['GET',  '#^/contributor/(\d+)(?:-([a-z0-9-]*))?$#', 'page_contributor'],
    ['GET',  '#^/my$#',                       'page_my'],
    ['GET',  '#^/account$#',                  'page_account'],
    ['POST', '#^/account$#',                  'do_account'],

    ['GET',  '#^/messages$#',                 'page_messages'],
    ['POST', '#^/messages$#',                 'do_messages'],
    ['GET',  '#^/api/messages$#',             'api_messages'],
    ['POST', '#^/api/messages/read$#',        'api_messages_read'],
    ['GET',  '#^/admin/review$#',             'page_admin_review'],
    ['POST', '#^/admin/review$#',             'do_admin_review'],
    ['GET',  '#^/admin/users$#',              'page_admin_users'],
    ['GET',  '#^/admin$#',                    'page_admin'],
    ['GET',  '#^/admin/audit$#',              'page_admin_audit'],
    ['GET',  '#^/admin/tags$#',               'page_admin_tags'],
    ['POST', '#^/admin/tags$#',               'do_admin_tags'],
    ['GET',  '#^/admin/synonyms$#',           'page_admin_synonyms'],
    ['POST', '#^/admin/synonyms$#',           'do_admin_synonyms'],
    ['GET',  '#^/admin/settings$#',           'page_admin_settings'],
    ['POST', '#^/admin/settings$#',           'do_admin_settings'],
    ['GET',  '#^/admin/backup$#',             'page_admin_backup'],
    ['POST', '#^/admin/backup$#',             'do_admin_backup'],
    ['GET',  '#^/admin/analytics$#',          'page_admin_analytics'],
    ['POST', '#^/admin/users$#',              'do_admin_users'],

    ['GET',  '#^/api/public/fixes$#',         'public_list_fixes'],
    ['GET',  '#^/api/public/fixes/(\d+)$#',   'public_get_fix'],
    ['GET',  '#^/api/public/tags$#',          'public_tags'],
    ['GET',  '#^/api/openapi\.json$#',        'public_openapi'],
    ['POST', '#^/mcp$#',                      'mcp_handle'],
    ['GET',  '#^/mcp$#',                      'mcp_handle'],
    ['DELETE', '#^/mcp$#',                    'mcp_handle'],

    ['GET',  '#^/api/me$#',                   'api_me'],
    ['GET',  '#^/api/webhook$#',              'api_webhook_get'],
    ['PUT',  '#^/api/webhook$#',              'api_webhook_put'],
    ['DELETE', '#^/api/webhook$#',            'api_webhook_delete'],
    ['POST', '#^/api/webhook/test$#',         'api_webhook_test'],
    ['POST', '#^/api/connect$#',              'api_connect_start'],
    ['POST', '#^/api/connect/token$#',        'api_connect_token'],
    ['GET',  '#^/connect$#',                  'page_connect'],
    ['POST', '#^/connect$#',                  'do_connect'],
    ['GET',  '#^/api/fixes$#',                'api_list_fixes'],
    ['POST', '#^/api/fixes$#',                'api_create_fix'],
    ['GET',  '#^/api/fixes/(\d+)$#',          'api_get_fix'],
    ['PATCH', '#^/api/fixes/(\d+)$#',         'api_update_fix'],
    ['DELETE', '#^/api/fixes/(\d+)$#',        'api_delete_fix'],
    ['GET',  '#^/api/fixes/(\d+)/revisions$#', 'api_fix_revisions'],
    ['GET',  '#^/api/fixes/(\d+)/revisions/(\d+)$#', 'api_fix_revision'],
    ['POST', '#^/api/fixes/(\d+)/worked$#',   'api_worked_add'],
    ['POST', '#^/api/fixes/(\d+)/comments$#', 'api_comment_add'],
    ['DELETE', '#^/api/fixes/(\d+)/worked$#', 'api_worked_remove'],
];

try {
    $allowed = false;
    foreach ($routes as [$m, $re, $handler]) {
        if (preg_match($re, $path, $args)) {
            if ($m === $method || ($m === 'GET' && $method === 'HEAD')) {
                array_shift($args);
                if (in_array($handler, AUTH_ONLY_HANDLERS, true) && auth_only() && !current_user()) {
                    require_login(); // logged-in-only library: send visitors to log in, then back here
                }
                $handler(...$args);
                exit;
            }
            $allowed = true;
        }
    }
    $isApi = str_starts_with($path, '/api/');
    if ($allowed) {
        $isApi ? api_error(405, 'Method not allowed.') : (http_response_code(405) && exit('Method not allowed'));
    }
    $isApi ? api_error(404, 'Unknown API endpoint.') : abort(404);
} catch (PDOException $ex) {
    error_log('[thatfixedit] DB error: ' . $ex->getMessage());
    http_response_code(500);
    exit('Database error. Please try again shortly.');
}
