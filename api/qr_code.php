<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function api_qr_data_uri(string $value): string
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        api_respond(503, ['erro' => 'Instale as dependências PHP com Composer para gerar os QR Codes.']);
    }
    require_once $autoload;

    try {
        $result = \Endroid\QrCode\Builder\Builder::create()
            ->writer(new \Endroid\QrCode\Writer\SvgWriter())
            ->data($value)
            ->encoding(new \Endroid\QrCode\Encoding\Encoding('UTF-8'))
            ->errorCorrectionLevel(new \Endroid\QrCode\ErrorCorrectionLevel\ErrorCorrectionLevelLow())
            ->size(240)
            ->margin(8)
            ->build();
        return $result->getDataUri();
    } catch (Throwable $error) {
        api_handle_error($error, 'QR generation');
    }
}
