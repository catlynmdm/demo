<?php

/**
 * Puts asset files and thumbnails on S3 (RustFS, a MinIO-compatible server) or Azure Blob (Azurite) when
 * CATLYN_TEST_ASSET_STORAGE says so; CI runs the storage tests both ways.
 * The setting is read when the container is built: clear var/cache/test after changing it.
 */

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $kind = $_SERVER['CATLYN_TEST_ASSET_STORAGE'] ?? getenv('CATLYN_TEST_ASSET_STORAGE') ?: 'local';
    $services = $container->services();

    if ($kind === 's3') {
        $services->set('catlyn_test.s3_client', Aws\S3\S3Client::class)->args([[
            'version' => 'latest',
            'region' => 'us-east-1',
            'endpoint' => '%env(default:catlyn_test.s3_endpoint:CATLYN_TEST_S3_ENDPOINT)%',
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => 'minioadmin', 'secret' => 'minioadmin'],
        ]]);
        $container->parameters()->set('catlyn_test.s3_endpoint', 'http://127.0.0.1:9000');
        $adapter = static fn (string $prefix) => ['aws' => ['client' => 'catlyn_test.s3_client', 'bucket' => 'catlyn', 'prefix' => $prefix]];
    } elseif ($kind === 'azure') {
        $services->set('catlyn_test.azure_service', AzureOss\Storage\Blob\BlobServiceClient::class)
            ->factory([AzureOss\Storage\Blob\BlobServiceClient::class, 'fromConnectionString'])
            ->args(['%env(default:catlyn_test.azure_dsn:CATLYN_TEST_AZURE_DSN)%']);
        $services->set('catlyn_test.azure_container', AzureOss\Storage\Blob\BlobContainerClient::class)
            ->factory([service('catlyn_test.azure_service'), 'getContainerClient'])
            ->args(['catlyn']);
        $container->parameters()->set(
            'catlyn_test.azure_dsn',
            'DefaultEndpointsProtocol=http;AccountName=devstoreaccount1;AccountKey=Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==;BlobEndpoint=http://127.0.0.1:10000/devstoreaccount1;'
        );
        foreach (['assets', 'thumbnails'] as $prefix) {
            $services->set("catlyn_test.azure_adapter.$prefix", AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter::class)
                ->args([service('catlyn_test.azure_container'), $prefix, null, AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter::ON_VISIBILITY_IGNORE]);
        }
        $adapter = static fn (string $prefix) => ['service' => "catlyn_test.azure_adapter.$prefix"];
    } else {
        return;
    }

    $container->extension('flysystem', ['storages' => [
        'catlyn.asset.storage' => $adapter('assets') + ['visibility' => 'public'],
        'catlyn.thumbnail.storage' => $adapter('thumbnails') + ['visibility' => 'public'],
    ]]);
};
