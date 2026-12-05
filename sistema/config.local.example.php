<?php
/*
================================================================
 CONFIG.LOCAL.EXAMPLE.PHP — MODELO do arquivo de ambiente/segredos
================================================================
 Este é o modelo VERSIONADO. Ele NÃO contém segredos reais.

 COMO USAR (em cada ambiente: seu PC e o servidor):
   1) Copie este arquivo para  config.local.php
   2) Preencha com os valores REAIS
   3) O config.local.php NÃO vai para o Git

 PowerShell:  Copy-Item config.local.example.php config.local.php
================================================================
*/

// 'local' (XAMPP) ou 'producao' (servidor)
$AMBIENTE = 'local';

if ($AMBIENTE === 'local') {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'crm_clinica');
    define('DB_USER', 'root');
    define('DB_PASS', '');
} else {
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'SEU_BANCO');
    define('DB_USER', 'SEU_USUARIO');
    define('DB_PASS', 'SUA_SENHA');
}
