<?php

$manifest = json_decode(
    file_get_contents(resource_path('data/pajama-media.json')),
    true,
    512,
    JSON_THROW_ON_ERROR,
);
$url = static fn (array $file): string => '/images/landings/pajamas/'.$file['path'];

return [
    'products' => array_map(static function (array $product) use ($url): array {
        $video = $product['video'];

        return [
            'images' => array_map(static fn (array $photo): array => [
                'src' => $url($photo),
                'thumb' => $url($photo['thumbnail']),
                'width' => $photo['width'],
                'height' => $photo['height'],
                'gallery_index' => $photo['gallery_index'],
                'primary' => $photo['primary'],
            ], $product['photos']),
            'video' => $video === null ? null : [
                'src' => $url($video),
                'poster' => $url($video['poster']),
                'thumb' => $url($video['thumbnail']),
                'width' => $video['width'],
                'height' => $video['height'],
                'gallery_index' => $video['gallery_index'],
            ],
        ];
    }, $manifest['products']),
];
