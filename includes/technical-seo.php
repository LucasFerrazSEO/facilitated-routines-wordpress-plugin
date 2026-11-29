<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// Technical SEO functionality for images and links
class FaciroTechnicalSEO {
    
    public function __construct() {
        add_action( 'wp_loaded', array( $this, 'init' ) );
    }
    
    public function init() {
        // Only run on front-end and if any option is enabled
        if ( is_admin() || ! $this->any_option_enabled() ) {
            return;
        }
        
        // Hook into content filters
        add_filter( 'the_content', array( $this, 'process_content' ), 20 );
        add_filter( 'widget_text', array( $this, 'process_content' ), 20 );
        add_filter( 'widget_custom_html_content', array( $this, 'process_content' ), 20 );
    }
    
    private function any_option_enabled() {
        return get_option( 'faciro_seo_alt_title_images', 0 ) ||
               get_option( 'faciro_seo_title_links', 0 ) ||
               get_option( 'faciro_seo_noreferrer_external', 0 ) ||
               get_option( 'faciro_seo_nofollow_external', 0 ) ||
               get_option( 'faciro_seo_external_new_tabs', 0 );
    }
    
    public function process_content( $content ) {
        if ( empty( $content ) || is_admin() ) {
            return $content;
        }
        
        // Process images
        if ( get_option( 'faciro_seo_alt_title_images', 0 ) ) {
            $content = $this->add_image_attributes( $content );
        }
        
        // Process links
        if ( get_option( 'faciro_seo_title_links', 0 ) ||
             get_option( 'faciro_seo_noreferrer_external', 0 ) ||
             get_option( 'faciro_seo_nofollow_external', 0 ) ||
             get_option( 'faciro_seo_external_new_tabs', 0 ) ) {
            $content = $this->add_link_attributes( $content );
        }
        
        return $content;
    }
    
    private function add_image_attributes( $content ) {
        // Pattern to match img tags
        $pattern = '/<img([^>]*)>/i';
        
        return preg_replace_callback( $pattern, array( $this, 'process_image_tag' ), $content );
    }
    
    private function process_image_tag( $matches ) {
        $img_tag = $matches[0];
        $attributes = $matches[1];
        
        // Parse existing attributes
        $attrs = $this->parse_attributes( $attributes );
        
        // Get image source
        $src = isset( $attrs['src'] ) ? $attrs['src'] : '';
        
        if ( empty( $src ) ) {
            return $img_tag;
        }
        
        // Get attachment ID from URL
        $attachment_id = $this->get_attachment_id_from_url( $src );
        
        // Add alt attribute if missing
        if ( ! isset( $attrs['alt'] ) || empty( $attrs['alt'] ) ) {
            $alt_text = '';
            
            if ( $attachment_id ) {
                // Get alt text from attachment
                $alt_text = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
                
                // If no alt text, use post title
                if ( empty( $alt_text ) ) {
                    $attachment = get_post( $attachment_id );
                    if ( $attachment ) {
                        $alt_text = $attachment->post_title;
                    }
                }
            }
            
            // If still no alt text, try to extract from filename
            if ( empty( $alt_text ) ) {
                $filename = basename( $src );
                $alt_text = pathinfo( $filename, PATHINFO_FILENAME );
                $alt_text = str_replace( array( '-', '_' ), ' ', $alt_text );
                $alt_text = ucwords( $alt_text );
            }
            
            if ( ! empty( $alt_text ) ) {
                $attrs['alt'] = esc_attr( $alt_text );
            }
        }
        
        // Add title attribute if missing
        if ( ! isset( $attrs['title'] ) || empty( $attrs['title'] ) ) {
            $title_text = '';
            
            if ( $attachment_id ) {
                $attachment = get_post( $attachment_id );
                if ( $attachment ) {
                    $title_text = $attachment->post_title;
                }
            }
            
            // If no title, use alt text
            if ( empty( $title_text ) && isset( $attrs['alt'] ) ) {
                $title_text = $attrs['alt'];
            }
            
            if ( ! empty( $title_text ) ) {
                $attrs['title'] = esc_attr( $title_text );
            }
        }
        
        // Rebuild img tag
        return '<img' . $this->build_attributes( $attrs ) . '>';
    }
    
    private function add_link_attributes( $content ) {
        // Pattern to match a tags
        $pattern = '/<a([^>]*)>/i';
        
        return preg_replace_callback( $pattern, array( $this, 'process_link_tag' ), $content );
    }
    
    private function process_link_tag( $matches ) {
        $link_tag = $matches[0];
        $attributes = $matches[1];
        
        // Parse existing attributes
        $attrs = $this->parse_attributes( $attributes );
        
        // Get href
        $href = isset( $attrs['href'] ) ? $attrs['href'] : '';
        
        if ( empty( $href ) ) {
            return $link_tag;
        }
        
        // Check if it's an external link
        $is_external = $this->is_external_link( $href );
        
        // Add title attribute if missing and option is enabled
        if ( get_option( 'faciro_seo_title_links', 0 ) && 
             ( ! isset( $attrs['title'] ) || empty( $attrs['title'] ) ) ) {
            
            // Get link text from content
            $link_text = $this->get_link_text( $link_tag );
            
            if ( ! empty( $link_text ) ) {
                $attrs['title'] = esc_attr( trim( wp_strip_all_tags( $link_text ) ) );
            }
        }
        
        // Process external link attributes
        if ( $is_external ) {
            $rel_attrs = isset( $attrs['rel'] ) ? explode( ' ', $attrs['rel'] ) : array();
            
            // Add noreferrer noopener external
            if ( get_option( 'faciro_seo_noreferrer_external', 0 ) ) {
                $required_attrs = array( 'noreferrer', 'noopener', 'external' );
                foreach ( $required_attrs as $attr ) {
                    if ( ! in_array( $attr, $rel_attrs ) ) {
                        $rel_attrs[] = $attr;
                    }
                }
            }
            
            // Add nofollow
            if ( get_option( 'faciro_seo_nofollow_external', 0 ) ) {
                if ( ! in_array( 'nofollow', $rel_attrs ) ) {
                    $rel_attrs[] = 'nofollow';
                }
            }
            
            // Add target="_blank" for external links
            if ( get_option( 'faciro_seo_external_new_tabs', 0 ) ) {
                if ( ! isset( $attrs['target'] ) || empty( $attrs['target'] ) ) {
                    $attrs['target'] = '_blank';
                }
            }
            
            // Update rel attribute
            if ( ! empty( $rel_attrs ) ) {
                $attrs['rel'] = implode( ' ', array_unique( $rel_attrs ) );
            }
        }
        
        // Rebuild link tag
        return '<a' . $this->build_attributes( $attrs ) . '>';
    }
    
    private function parse_attributes( $attribute_string ) {
        $attributes = array();
        
        // Remove extra whitespace and normalize
        $attribute_string = trim( $attribute_string );
        
        if ( empty( $attribute_string ) ) {
            return $attributes;
        }
        
        // Parse attributes with values (name="value" or name='value')
        preg_match_all( '/(\w+)=["\']([^"\']*)["\']/', $attribute_string, $matches, PREG_SET_ORDER );
        
        foreach ( $matches as $match ) {
            $attributes[ $match[1] ] = $match[2];
        }
        
        // Remove parsed attributes from the string to avoid double parsing
        $remaining_string = $attribute_string;
        foreach ( $attributes as $name => $value ) {
            $remaining_string = preg_replace( '/\b' . preg_quote( $name, '/' ) . '=["\'][^"\']*["\']/', '', $remaining_string );
        }
        
        // Parse boolean attributes - only match complete words that are not already parsed
        // Use word boundaries to avoid partial matches
        preg_match_all( '/\b(\w+)(?=\s|$)/', $remaining_string, $boolean_matches );
        
        foreach ( $boolean_matches[1] as $attr ) {
            // Only add valid HTML attributes with reasonable length
            // Exclude common words that might be parsed incorrectly
            $excluded_words = array( 'de', 'da', 'do', 'em', 'na', 'no', 'para', 'com', 'por', 'sobre', 'the', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by' );
            
            if ( strlen( $attr ) >= 2 && 
                 $this->is_valid_html_attribute( $attr ) && 
                 ! in_array( strtolower( $attr ), $excluded_words ) ) {
                $attributes[ $attr ] = $attr;
            }
        }
        
        return $attributes;
    }
    
    private function is_valid_html_attribute( $attr ) {
        // Common HTML attributes that can be boolean or have values
        $valid_attrs = array(
            'href', 'src', 'alt', 'title', 'target', 'rel', 'class', 'id', 'style',
            'disabled', 'checked', 'selected', 'readonly', 'multiple', 'required',
            'autofocus', 'autocomplete', 'placeholder', 'maxlength', 'minlength',
            'size', 'rows', 'cols', 'tabindex', 'accesskey', 'contenteditable',
            'draggable', 'hidden', 'spellcheck', 'translate', 'dir', 'lang'
        );
        
        return in_array( strtolower( $attr ), $valid_attrs );
    }
    
    private function build_attributes( $attributes ) {
        $output = '';
        
        foreach ( $attributes as $name => $value ) {
            if ( $value === $name ) {
                // Boolean attribute
                $output .= ' ' . esc_attr( $name );
            } else {
                $output .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
            }
        }
        
        return $output;
    }
    
    private function get_attachment_id_from_url( $url ) {
        // Remove query parameters
        $url = preg_replace( '/\?.*/', '', $url );
        
        // Create cache key
        $cache_key = 'faciro_attachment_id_' . md5( $url );
        
        // Try to get from cache first
        $attachment_id = wp_cache_get( $cache_key, 'facilitated_routines' );
        
        if ( $attachment_id !== false ) {
            return $attachment_id ?: false;
        }
        
        // Try using WordPress built-in function first
        $attachment_id = attachment_url_to_postid( $url );
        
        if ( $attachment_id ) {
            wp_cache_set( $cache_key, $attachment_id, 'facilitated_routines', HOUR_IN_SECONDS );
            return $attachment_id;
        }
        
        // Fallback: Try with different URL variations
        $upload_dir = wp_upload_dir();
        $base_url = $upload_dir['baseurl'];
        
        // Remove base URL to get relative path
        $relative_path = str_replace( $base_url, '', $url );
        
        if ( $relative_path !== $url ) {
            // Try with relative path
            $attachment_id = attachment_url_to_postid( $base_url . $relative_path );
            
            if ( $attachment_id ) {
                wp_cache_set( $cache_key, $attachment_id, 'facilitated_routines', HOUR_IN_SECONDS );
                return $attachment_id;
            }
        }
        
        // Cache negative result to avoid repeated queries
        wp_cache_set( $cache_key, 0, 'facilitated_routines', HOUR_IN_SECONDS );
        return false;
    }
    
    private function get_link_text( $link_tag ) {
        // Extract text content between opening and closing tags
        // This is a simplified approach - in production you might want to use DOMDocument
        preg_match( '/<a[^>]*>(.*?)<\/a>/i', $link_tag, $matches );
        
        if ( isset( $matches[1] ) ) {
            return trim( wp_strip_all_tags( $matches[1] ) );
        }
        
        return '';
    }
    
    private function is_external_link( $url ) {
        // Skip if no protocol
        if ( ! preg_match( '/^https?:\/\//', $url ) ) {
            return false;
        }
        
        $site_url = home_url();
        $site_domain = wp_parse_url( $site_url, PHP_URL_HOST );
        $link_domain = wp_parse_url( $url, PHP_URL_HOST );
        
        // Check if it's a different domain
        if ( $link_domain && $link_domain !== $site_domain ) {
            return true;
        }
        
        // Check if it's a mailto or tel link
        if ( preg_match( '/^(mailto|tel):/', $url ) ) {
            return true;
        }
        
        return false;
    }
}

// Initialize the Technical SEO functionality
new FaciroTechnicalSEO();
