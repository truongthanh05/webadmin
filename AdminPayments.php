<?php
declare(strict_types=1);

final class AdminPayments {
    public static function dispatch(PDO $db,string $action,array $input,array $query,string $actor): array {
        $root=getenv('NRO_PAYMENT_WEB_ROOT')?:dirname(__DIR__).'/nrovipxyz-web';
        if(!is_file($root.'/payments/bootstrap.php')||!is_file($root.'/vendor/autoload.php'))throw new PanelError('Chưa cấu hình đường dẫn Web User hoặc chưa cài dependencies.',503);
        require_once $root.'/vendor/autoload.php';require_once $root.'/payments/bootstrap.php';
        try {
            $env=is_readable($root.'/.env')?Dotenv\Dotenv::parse(file_get_contents($root.'/.env')):[];
            $get=static fn(string $k,string $d='')=>(string)($env[$k]??getenv($k)?:$d);
            $c=['enabled'=>filter_var($get('SEPAY_ENABLED','false'),FILTER_VALIDATE_BOOL),'api_base_url'=>$get('SEPAY_API_BASE_URL','https://userapi.sepay.vn/v2'),'api_token'=>$get('SEPAY_API_TOKEN'),
                'bank_id'=>$get('SEPAY_BANK_ACCOUNT_ID'),'bank_account'=>$get('SEPAY_BANK_ACCOUNT'),'bank_code'=>$get('SEPAY_BANK_CODE','MB'),'bank_bin'=>$get('SEPAY_BANK_BIN','970422'),'account_name'=>$get('SEPAY_ACCOUNT_NAME'),
                'qr_base_url'=>'https://vietqr.app/img','content'=>$get('SEPAY_DEFAULT_CONTENT','NAP GAME'),'start_at'=>$get('SEPAY_RECONCILE_FROM','2026-12-11 00:00:00')];
            $service=new NroPayments\PaymentService($db,$c);$client=new NroPayments\SepayClient($c);
            return match($action) {
                'report'=>$service->report($query),
                'settings'=>$service->saveSettings($input['settings']??[],Panel::number($input['revision']??null,1,2147483647),$actor),
                'sync-va'=>$service->syncVas($client),
                'reconcile'=>$service->reconcile($client),
                'va'=>$service->setVa((string)($input['id']??''),(bool)($input['enabled']??false),$actor),
                'match'=>$service->manualMatch(Panel::number($input['transaction']??null,1,PHP_INT_MAX),Panel::number($input['order']??null,1,PHP_INT_MAX),(string)($input['reason']??''),$actor),
                'retry'=>$service->retryDelivery(Panel::number($input['id']??null,1,PHP_INT_MAX),(string)($input['reason']??''),$actor),
                default=>throw new PanelError('Không có thao tác thanh toán.',404)
            };
        }catch(NroPayments\PaymentError $e){throw new PanelError($e->getMessage(),409);}
    }
}
