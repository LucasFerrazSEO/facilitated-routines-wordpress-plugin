<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'faciro_get_filesystem' ) ) {
function faciro_get_filesystem() {
    global $wp_filesystem;
    if ( $wp_filesystem && is_object( $wp_filesystem ) ) { return $wp_filesystem; }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $creds = request_filesystem_credentials( admin_url(), '', false, false, null );
    if ( ! WP_Filesystem( $creds ) ) {
        // Attempt direct method silently.
        if ( ! WP_Filesystem() ) { return false; }
    }
    return $wp_filesystem;
}
}
if ( ! function_exists( 'faciro_remove_image_metadata' ) ) {
function faciro_remove_image_metadata( $file_path ) {
    // Check if the file exists and is an image
    if ( ! file_exists( $file_path ) || ! wp_check_filetype( $file_path, array( 'jpg|jpeg|png|gif|webp' ) )['ext'] ) {
        return false;
    }
    
    // Get image info
    $image_info = wp_getimagesize( $file_path );
    if ( ! $image_info ) {
        return false;
    }
    
    $mime_type = $image_info['mime'];
    
    // Create a new image resource based on the file type
    switch ( $mime_type ) {
        case 'image/jpeg':
            $image = imagecreatefromjpeg( $file_path );
            if ( ! $image ) return false;
            // Remove EXIF data by recreating the image
            $result = imagejpeg( $image, $file_path, 90 );
            return $result;
            
        case 'image/png':
            $image = imagecreatefrompng( $file_path );
            if ( ! $image ) return false;
            // PNG doesn't have EXIF, but we can remove other metadata
            $result = imagepng( $image, $file_path, 6 );
            return $result;
            
        case 'image/gif':
            $image = imagecreatefromgif( $file_path );
            if ( ! $image ) return false;
            // GIF doesn't have EXIF, but we can remove other metadata
            $result = imagegif( $image, $file_path );
            return $result;
            
        case 'image/webp':
            if ( function_exists( 'imagecreatefromwebp' ) ) {
                $image = imagecreatefromwebp( $file_path );
                if ( ! $image ) return false;
                $result = imagewebp( $image, $file_path, 90 );
                return $result;
            }
            return false;
            
        default:
            return false;
    }
}
}

if ( ! function_exists( 'faciro_rename_attachment_to_post_title' ) ) {
function faciro_rename_attachment_to_post_title( $attachment_id, $parent_post_id ) {
    $file_path = get_attached_file( $attachment_id );
    if ( ! $file_path || ! file_exists( $file_path ) ) { return 'skip'; }
    if ( ! faciro_is_image_attachment( $attachment_id ) ) { return 'skip'; }
    
    $slug = faciro_slug_from_post( $parent_post_id );
    if ( '' === $slug ) { return 'skip'; }
    
    $pathinfo = pathinfo( $file_path );
    $ext      = isset( $pathinfo['extension'] ) ? strtolower( $pathinfo['extension'] ) : '';
    if ( '' === $ext ) { return 'skip'; }
    
    $dir  = $pathinfo['dirname'];
    $current_filename = isset( $pathinfo['filename'] ) ? $pathinfo['filename'] : '';
    $dest = wp_unique_filename( $dir, $slug . '.' . $ext );
    
    // Verificar se o arquivo JÁ tem o slug correto no nome
    $already_has_slug = false;
    if ( $current_filename && strpos( $current_filename, $slug ) === 0 ) {
        // O nome do arquivo começa com o slug (pode ter sufixo numérico como -1, -2, etc)
        $already_has_slug = true;
    }
    
    $uploads = wp_get_upload_dir();
    $renamed = false;
    $final_path = $file_path;
    $relative = ltrim( str_replace( $uploads['basedir'], '', $file_path ), '/' );
    
    // Só altera o anexo quem pode editar o anexo e o post
    if ( ! current_user_can( 'edit_post', $attachment_id ) || ! current_user_can( 'edit_post', $parent_post_id ) ) { return 'skip'; }

    $needs_rename = ! $already_has_slug && $dest !== $pathinfo['basename'];
    $updates      = faciro_image_field_updates( $attachment_id, $parent_post_id );
    if ( ! $needs_rename && ! $updates && ! (int) get_option( 'faciro_remove_metadata', 0 ) ) { return 'skip'; }

    // Imagem usada em outro lugar não é alterada
    $usage = array( 'thumb_post' => $parent_post_id, 'skip_content_of' => $parent_post_id, 'parent' => true );
    if ( faciro_attachment_in_use( $attachment_id, $usage ) ) { return 'skip'; }

    // Renomear quebraria a imagem citada no próprio conteúdo
    if ( $needs_rename ) {
        $usage['skip_content_of'] = 0;
        $needs_rename = ! faciro_attachment_in_use( $attachment_id, $usage );
    }

    // Se o arquivo NÃO tem o slug, renomear
    if ( $needs_rename && $dest !== $pathinfo['basename'] ) {
        $new_path = trailingslashit( $dir ) . $dest;
        $fs = faciro_get_filesystem();
        
        if ( $fs && is_object( $fs ) ) {
            if ( ! $fs->move( $file_path, $new_path, true ) ) { 
                return 'error'; 
            }
        } else {
            // Fallback se FS API não estiver disponível
            if ( @copy( $file_path, $new_path ) ) { 
                wp_delete_file( $file_path ); 
            } else { 
                return 'error'; 
            }
        }
        
        if ( false === strpos( $new_path, $uploads['basedir'] ) ) { return 'error'; }
        $relative = ltrim( str_replace( $uploads['basedir'], '', $new_path ), '/' );
        
        update_attached_file( $attachment_id, $new_path );
        update_post_meta( $attachment_id, '_wp_attached_file', $relative );
        
        $meta = wp_generate_attachment_metadata( $attachment_id, $new_path );
        if ( ! is_wp_error( $meta ) && ! empty( $meta ) ) { 
            wp_update_attachment_metadata( $attachment_id, $meta ); 
        }
        
        $new_url = trailingslashit( $uploads['baseurl'] ) . $relative;
        wp_update_post( array( 
            'ID' => $attachment_id, 
            'guid' => esc_url_raw( $new_url ), 
            'post_name' => sanitize_title( $dest ) 
        ) );
        
        $final_path = $new_path;
        $renamed = true;
    }
    
    // SEMPRE executar estas funções, independente de ter renomeado ou não
    
    // 1. Preencher campos de imagem (title, description, caption)
    if ( $updates ) {
        $updates['ID'] = $attachment_id;
        wp_update_post( wp_slash( $updates ) );
    }
    
    // 2. Remover metadata EXIF se a opção estiver ativada
    if ( (int) get_option( 'faciro_remove_metadata', 0 ) ) {
        faciro_remove_image_metadata( $final_path );
        
        // Também remover metadata de todas as miniaturas geradas
        $meta = wp_get_attachment_metadata( $attachment_id );
        if ( $meta && isset( $meta['sizes'] ) ) {
            foreach ( $meta['sizes'] as $size => $size_data ) {
                if ( isset( $size_data['file'] ) ) {
                    $thumb_path = trailingslashit( $uploads['basedir'] ) . trailingslashit( dirname( $relative ) ) . $size_data['file'];
                    if ( file_exists( $thumb_path ) ) {
                        faciro_remove_image_metadata( $thumb_path );
                    }
                }
            }
        }
    }
    
    // Retornar 'skip' se não renomeou (mas processou outras funções), ou true se renomeou
    return $renamed ? true : 'skip';
}}
add_action( 'save_post', function( $post_id, $post, $update ){
    if ( ! (int) get_option( 'faciro_rename_on_upload', 0 ) ) { return; }
    if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) { return; }
    if ( wp_is_post_revision( $post_id ) ) { return; }
    if ( 'auto-draft' === $post->post_status ) { return; }
    $thumb_id = get_post_thumbnail_id( $post_id );
    if ( ! $thumb_id ) { return; }
    faciro_rename_attachment_to_post_title( $thumb_id, $post_id );
}, 20, 3 );

/**
 * Image fields (title, description, caption) that differ from the post content
 */
function faciro_image_field_updates( $attachment_id, $parent_post_id ) {
    if ( ! $attachment_id || ! $parent_post_id ) { return array(); }
    
    $post = get_post( $parent_post_id );
    if ( ! $post ) { return array(); }
    
    $attachment = get_post( $attachment_id );
    if ( ! $attachment ) { return array(); }
    
    $updates = array();
    
    // Fill image title
    if ( (int) get_option( 'faciro_fill_image_title', 0 ) ) {
        $image_title = sanitize_text_field( $post->post_title );
        if ( $image_title && $attachment->post_title !== $image_title ) {
            $updates['post_title'] = $image_title;
        }
    }
    
    // Fill image description
    if ( (int) get_option( 'faciro_fill_image_description', 0 ) ) {
        $description = '';
        if ( $post->post_excerpt ) {
            $description = sanitize_textarea_field( $post->post_excerpt );
        } elseif ( $post->post_content ) {
            // Strip HTML tags and limit length
            $description = wp_trim_words( wp_strip_all_tags( $post->post_content ), 20 );
        }
        
        if ( $description && $attachment->post_content !== $description ) {
            $updates['post_content'] = $description;
        }
    }
    
    // Fill image caption
    if ( (int) get_option( 'faciro_fill_image_caption', 0 ) ) {
        $caption = '';
        if ( $post->post_excerpt ) {
            $caption = sanitize_textarea_field( $post->post_excerpt );
        } elseif ( $post->post_content ) {
            // Strip HTML tags and limit length for caption
            $caption = wp_trim_words( wp_strip_all_tags( $post->post_content ), 15 );
        }
        
        if ( $caption && $attachment->post_excerpt !== $caption ) {
            $updates['post_excerpt'] = $caption;
        }
    }
    
    return $updates;
}

// Hook to remove metadata on image upload
add_action( 'add_attachment', function( $attachment_id ) {
    // Only process if remove metadata option is enabled
    if ( ! (int) get_option( 'faciro_remove_metadata', 0 ) ) {
        return;
    }
    
    // Check if it's an image
    if ( ! faciro_is_image_attachment( $attachment_id ) ) {
        return;
    }
    
    $file_path = get_attached_file( $attachment_id );
    if ( ! $file_path || ! file_exists( $file_path ) ) {
        return;
    }
    
    // Remove metadata from the main image file
    faciro_remove_image_metadata( $file_path );
    
    // Remove metadata from all thumbnails if they exist
    $meta = wp_get_attachment_metadata( $attachment_id );
    if ( $meta && isset( $meta['sizes'] ) ) {
        $uploads = wp_get_upload_dir();
        $relative_path = get_post_meta( $attachment_id, '_wp_attached_file', true );
        
        foreach ( $meta['sizes'] as $size => $size_data ) {
            if ( isset( $size_data['file'] ) ) {
                $thumb_path = trailingslashit( $uploads['basedir'] ) . trailingslashit( dirname( $relative_path ) ) . $size_data['file'];
                if ( file_exists( $thumb_path ) ) {
                    faciro_remove_image_metadata( $thumb_path );
                }
            }
        }
    }
}, 20 );
