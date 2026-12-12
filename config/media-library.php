<?php

declare(strict_types=1);

use Spatie\MediaLibrary\Conversions\ImageGenerators\Image;
use Spatie\MediaLibrary\Conversions\ImageGenerators\Webp;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Spatie\MediaLibrary\Downloaders\DefaultDownloader;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\MediaCollections\Models\Observers\MediaObserver;
use Spatie\MediaLibrary\ResponsiveImages\Jobs\GenerateResponsiveImagesJob;
use Spatie\MediaLibrary\ResponsiveImages\TinyPlaceholderGenerator\Blurred;
use Spatie\MediaLibrary\ResponsiveImages\WidthCalculator\FileSizeOptimizedWidthCalculator;
use Spatie\MediaLibrary\Support\FileNamer\DefaultFileNamer;
use Spatie\MediaLibrary\Support\FileRemover\DefaultFileRemover;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;
use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

return [
    'disk_name' => env('MEDIA_DISK', 'local'),

    'conversions_disk_name' => env('MEDIA_CONVERSIONS_DISK', null),

    'max_file_size' => 1024 * 1024 * 10,

    'disallowed_extensions' => FileAdder::$defaultDisallowedExtensions,

    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],

    'queue_connection_name' => env('QUEUE_CONNECTION', 'sync'),

    'queue_name' => env('MEDIA_QUEUE', ''),

    'queue_conversions_by_default' => env('QUEUE_CONVERSIONS_BY_DEFAULT', true),

    'queue_conversions_after_database_commit' => env('QUEUE_CONVERSIONS_AFTER_DB_COMMIT', true),

    'media_model' => Media::class,

    'media_observer' => MediaObserver::class,

    'use_default_collection_serialization' => false,

    'file_namer' => DefaultFileNamer::class,

    'path_generator' => DefaultPathGenerator::class,

    'file_remover_class' => DefaultFileRemover::class,

    'custom_path_generators' => [],

    'url_generator' => DefaultUrlGenerator::class,

    'moves_media_on_update' => false,

    'version_urls' => false,

    'image_optimizers' => [],

    'image_generators' => [
        Image::class,
        Webp::class,
    ],

    'temporary_directory_path' => null,

    'image_driver' => env('IMAGE_DRIVER', 'gd'),

    'jobs' => [
        'perform_conversions' => PerformConversionsJob::class,
        'generate_responsive_images' => GenerateResponsiveImagesJob::class,
    ],

    'media_downloader' => DefaultDownloader::class,

    'media_downloader_ssl' => env('MEDIA_DOWNLOADER_SSL', true),

    'temporary_url_default_lifetime' => env('MEDIA_TEMPORARY_URL_DEFAULT_LIFETIME', 5),

    'remote' => [
        'extra_headers' => [
            'CacheControl' => 'max-age=604800',
        ],
    ],

    'responsive_images' => [
        'width_calculator' => FileSizeOptimizedWidthCalculator::class,
        'use_tiny_placeholders' => false,
        'tiny_placeholder_generator' => Blurred::class,
    ],

    'enable_vapor_uploads' => false,

    'default_loading_attribute_value' => null,

    'prefix' => env('MEDIA_PREFIX', ''),

    'force_lazy_loading' => env('FORCE_MEDIA_LIBRARY_LAZY_LOADING', true),
];
