<?php
/** SchemaStudio connector — MODX Revolution 2/3. */
ini_set('display_errors','0');
ini_set('log_errors','1');

// SEC-R13: block the installation payload before MODX bootstrap.
if (
    basename(__DIR__) === 'schemastudio' &&
    basename(dirname(__DIR__)) === 'components' &&
    basename(dirname(__DIR__, 2)) === 'assets' &&
    basename(dirname(__DIR__, 3)) === '_install' &&
    basename(dirname(__DIR__, 4)) === 'schemastudio'
) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'success' => false,
        'message' => 'Доступ запрещён.',
        'object' => array()
    ), JSON_UNESCAPED_UNICODE);
    exit;
}

// MODX may exit from its request handler. The buffer also runs on exit.
ob_start(static function ($body) {
    $data = json_decode($body, true);
    if (is_array($data) && array_key_exists('success',$data)) return $body;
    error_log('[SchemaStudio] Connector returned an invalid JSON response ('.strlen($body).' bytes). See PHP/MODX error log.');
    if (!headers_sent()) {
        if (http_response_code() < 400) http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }
    return json_encode(array('success'=>false,'message'=>'Некорректный ответ MODX. Проверьте авторизацию и журналы PHP/MODX.','object'=>array()),JSON_UNESCAPED_UNICODE);
});
try {
    require_once dirname(__DIR__, 3) . '/config.core.php';
    require_once MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
    require_once MODX_CONNECTORS_PATH . 'index.php';
    $coreBase = realpath(MODX_CORE_PATH);
    $compat = $coreBase === false ? '' : str_replace(DIRECTORY_SEPARATOR, '/', $coreBase).'/components/schemastudio/compatibility.php';
    $canonical = $compat === '' ? false : realpath($compat);
    if ($canonical === false || str_replace(DIRECTORY_SEPARATOR, '/', $canonical) !== $compat || !is_file($compat)) {
        throw new RuntimeException('SchemaStudio compatibility file is unavailable at the installed path.');
    }
    require_once $compat;
    $corePath = SchemaStudioModxCompat::corePath($modx);
    $modx->lexicon->load('schemastudio:default');
    $modx->request->handleRequest(array('processors_path'=>SchemaStudioModxCompat::coreDirectory($corePath,'processors'),'location'=>''));
} catch (Throwable $e) {
    error_log('[SchemaStudio] Connector failure: '.$e->getMessage());
    if (!headers_sent()) http_response_code(500);
    echo json_encode(array('success'=>false,'message'=>'Ошибка коннектора SchemaStudio. Проверьте журнал PHP/MODX.','object'=>array()),JSON_UNESCAPED_UNICODE);
}
