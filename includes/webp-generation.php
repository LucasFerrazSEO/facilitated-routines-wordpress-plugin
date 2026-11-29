<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( (int) get_option( 'faciro_enable_webp', 0 ) ) {
    add_filter( 'wp_generate_attachment_metadata', function( $metadata, $attachment_id ){
        $file = get_attached_file( $attachment_id );
        if ( ! $file || ! file_exists( $file ) ) { return $metadata; }
        $ext = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'jpg','jpeg','png' ), true ) ) { return $metadata; }
        if ( ! function_exists( 'imagewebp' ) ) { return $metadata; }
        $base = wp_normalize_path( $file );
        $webp_main = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $base );
        if ( $ext === 'png' ) { $src = @imagecreatefrompng( $base ); if ( $src ) { imagepalettetotruecolor($src); imagealphablending($src, true); imagesavealpha($src, true); imagewebp( $src, $webp_main, 88 ); } }
        else { $src = @imagecreatefromjpeg( $base ); if ( $src ) { imagewebp( $src, $webp_main, 85 ); } }
        if ( ! empty( $metadata['sizes'] ) ) {
            foreach ( $metadata['sizes'] as $size ) {
                if ( empty( $size['file'] ) ) { continue; }
                $p = trailingslashit( dirname( $base ) ) . $size['file'];
                if ( ! file_exists( $p ) ) { continue; }
                $webp = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $p );
                $ext2 = strtolower( pathinfo( $p, PATHINFO_EXTENSION ) );
                if ( $ext2 === 'png' ) { $s = @imagecreatefrompng( $p ); if ( $s ) { imagepalettetotruecolor($s); imagealphablending($s, true); imagesavealpha($s, true); imagewebp( $s, $webp, 88 ); } }
                else { $s = @imagecreatefromjpeg( $p ); if ( $s ) { imagewebp( $s, $webp, 85 ); } }
            }
        }
        return $metadata;
    }, 20, 2 );
}
