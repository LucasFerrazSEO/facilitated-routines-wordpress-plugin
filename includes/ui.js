jQuery(function($){
    // Add smooth animations and better UX
    function addLoadingAnimation($btn) {
        $btn.addClass('loading');
        const originalText = $btn.text();
        $btn.data('original-text', originalText);
        $btn.html('⏳ ' + originalText.replace(/^[🚀🗑️🔎🔍🔧]+\s*/, '') + '...');
    }
    
    function removeLoadingAnimation($btn) {
        $btn.removeClass('loading');
        const originalText = $btn.data('original-text');
        if (originalText) {
            $btn.text(originalText);
        }
    }
    
    function showNotification(message, type = 'success') {
        const $notification = $('<div>').addClass('fr-notification fr-notification-' + type).text(message);
        $('body').append($notification);
        setTimeout(() => $notification.addClass('show'), 100);
        setTimeout(() => {
            $notification.removeClass('show');
            setTimeout(() => $notification.remove(), 300);
        }, 3000);
    }
    
    function runner(cfg){
        let running=false, total=0, processed=0, page=1, batch=25, renamed=0, skipped=0, errors=0, found=0, deleted=0;
        function bar($bar,$stats){
            const pct = total>0 ? Math.min(100, Math.round((processed/total)*100)) : 0;
            $bar.attr({'role':'progressbar','aria-valuemin':0,'aria-valuemax':100,'aria-valuenow':pct});$bar.css({width: pct+'%'});
            $stats.html('<span class="fr-stats-item">📊 Processados: <strong>' + processed + '</strong> de <strong>' + total + '</strong></span> | ' +
                       '<span class="fr-stats-item">✅ Renomeados: <strong>' + renamed + '</strong></span> | ' +
                       '<span class="fr-stats-item">⏭️ Ignorados: <strong>' + skipped + '</strong></span> | ' +
                       '<span class="fr-stats-item">❌ Erros: <strong>' + errors + '</strong></span> | ' +
                       '<span class="fr-stats-item">🗑️ Apagados: <strong>' + deleted + '</strong></span> | ' +
                       '<span class="fr-stats-item">🔍 Encontrados: <strong>' + found + '</strong></span>');
        }
        function finish($btn,$stats){ 
            running=false; 
            removeLoadingAnimation($btn);
            if(processed>=total && total > 0){ 
                $stats.append(' <span class="fr-completed">✅ Concluído com sucesso!</span>');
                showNotification('Operação concluída com sucesso!', 'success');
            } else if (total === 0) {
                $stats.append(' <span class="fr-no-items">ℹ️ Nenhum item encontrado para processar.</span>');
                showNotification('Nenhum item encontrado para processar.', 'info');
            }
        }
        function process($btn,$bar,$stats,$list){
            $.post(FACIROI18N.ajaxUrl, { action: cfg.process, _ajax_nonce: cfg.nonceProcess, page: page, batch: batch })
            .done(function(resp){
                if(!resp || !resp.success){ 
                    finish($btn,$stats); 
                    showNotification('Erro ao processar: ' + (resp.data?.message || 'Erro desconhecido'), 'error');
                    return; 
                }
                const d = resp.data || {};
                processed += d.processed||0; renamed+=d.renamed||0; skipped+=d.skipped||0; errors+=d.errors||0; deleted+=d.deleted||0; found+=d.found||0;
                if(d.items && $list){ 
                    if(d.items.length && $list.is(':hidden')){ 
                        $list.prev('h3').show(); 
                        $list.show();
                    } 
                    d.items.forEach(function(it){ 
                        $list.append('<li class="fr-list-item">' + it + '</li>');
                    }); 
                }
                bar($bar,$stats);
                if(d.done || processed>=total){ finish($btn,$stats); return; }
                page++; setTimeout(function(){ process($btn,$bar,$stats,$list); }, 120);
            }).fail(function(){ 
                finish($btn,$stats); 
                showNotification('Erro de conexão. Tente novamente.', 'error');
            });
        }
        this.start = function($btn,$barWrap,$bar,$stats,$list){
            if(running){ return; }
            running=true; 
            addLoadingAnimation($btn);
            $barWrap.show(); 
            $bar.css({width:'0%'}); 
            $stats.html('<span class="fr-preparing">⏳ Preparando operação...</span>');
            // Limpar a lista de resultados ao iniciar nova checagem
            if($list){ 
                $list.empty(); 
                $list.hide();
                // Esconder o título da lista também
                $list.prev('h3').hide();
            }
            $.post(FACIROI18N.ajaxUrl, { action: cfg.prepare, _ajax_nonce: cfg.noncePrepare })
            .done(function(resp){
                if(!resp || !resp.success){ 
                    finish($btn,$stats); 
                    showNotification('Erro ao preparar operação: ' + (resp.data?.message || 'Erro desconhecido'), 'error');
                    return; 
                }
                const d = resp.data || {}; total = d.total||0; batch = d.batch||batch; processed=renamed=skipped=errors=found=deleted=0; page=1;
                bar($bar,$stats);
                if(total===0){ finish($btn,$stats); return; }
                process($btn,$bar,$stats,$list);
            }).fail(function(){ 
                finish($btn,$stats); 
                showNotification('Erro de conexão. Tente novamente.', 'error');
            });
        };
    }
    // Tab switching is now handled in admin-ui.php for Settings page
    // This code is kept for other pages that might use it
    $('.nav-tab[data-fr-tab]').on('click', function(e){
        e.preventDefault();
        const $clickedTab = $(this);
        const tab = $clickedTab.data('fr-tab');
        
        // Add smooth transition
        $('.fr-panel').fadeOut(200, function() {
            $('.nav-tab').removeClass('nav-tab-active');
            $clickedTab.addClass('nav-tab-active');
            $('.fr-panel-'+tab).fadeIn(300);
        });
    });
    const r1 = new runner({ prepare:'faciro_settings_prepare_bulk', process:'faciro_settings_process_bulk', noncePrepare:FACIROI18N.noncePrepare, nonceProcess:FACIROI18N.nonceProcess });
    $('#fr-run').on('click', function(e){ e.preventDefault(); r1.start($(this), $('#fr-progress'), $('#fr-bar'), $('#fr-stats')); });
    const r2 = new runner({ prepare:'faciro_settings_prepare_clean', process:'faciro_settings_process_clean', noncePrepare:FACIROI18N.noncePrepareClean, nonceProcess:FACIROI18N.nonceProcessClean });
    $('#fr-clean-run').on('click', function(e){ e.preventDefault(); r2.start($(this), $('#fr-clean-progress'), $('#fr-clean-bar'), $('#fr-clean-stats'), $('#fr-clean-list')); });
    const r3 = new runner({ prepare:'faciro_settings_prepare_find', process:'faciro_settings_process_find', noncePrepare:FACIROI18N.noncePrepareFind, nonceProcess:FACIROI18N.nonceProcessFind });
    $('#fr-find-run').on('click', function(e){ e.preventDefault(); r3.start($(this), $('#fr-find-progress'), $('#fr-find-bar'), $('#fr-find-stats'), $('#fr-find-list')); });
    const r4 = new runner({ prepare:'faciro_settings_prepare_broken', process:'faciro_settings_process_broken', noncePrepare:FACIROI18N.noncePrepareBroken, nonceProcess:FACIROI18N.nonceProcessBroken });
    $('#fr-broken-run').on('click', function(e){ e.preventDefault(); r4.start($(this), $('#fr-broken-progress'), $('#fr-broken-bar'), $('#fr-broken-stats'), $('#fr-broken-list')); });
    const r6 = new runner({ prepare:'faciro_settings_prepare_broken_links', process:'faciro_settings_process_broken_links', noncePrepare:FACIROI18N.noncePrepareBrokenLinks, nonceProcess:FACIROI18N.nonceProcessBrokenLinks });
    $('#fr-broken-links-run').on('click', function(e){ e.preventDefault(); r6.start($(this), $('#fr-broken-links-progress'), $('#fr-broken-links-bar'), $('#fr-broken-links-stats'), $('#fr-broken-links-list')); });
    const r8 = new runner({ prepare:'faciro_settings_prepare_pages_without_internal_links', process:'faciro_settings_process_pages_without_internal_links', noncePrepare:FACIROI18N.noncePreparePagesWithoutInternalLinks, nonceProcess:FACIROI18N.nonceProcessPagesWithoutInternalLinks });
    $('#fr-pages-without-internal-links-run').on('click', function(e){ e.preventDefault(); r8.start($(this), $('#fr-pages-without-internal-links-progress'), $('#fr-pages-without-internal-links-bar'), $('#fr-pages-without-internal-links-stats'), $('#fr-pages-without-internal-links-list')); });
    const r9 = new runner({ prepare:'faciro_settings_prepare_pages_without_external_links', process:'faciro_settings_process_pages_without_external_links', noncePrepare:FACIROI18N.noncePreparePagesWithoutExternalLinks, nonceProcess:FACIROI18N.nonceProcessPagesWithoutExternalLinks });
    $('#fr-pages-without-external-links-run').on('click', function(e){ e.preventDefault(); r9.start($(this), $('#fr-pages-without-external-links-progress'), $('#fr-pages-without-external-links-bar'), $('#fr-pages-without-external-links-stats'), $('#fr-pages-without-external-links-list')); });
    $('#fr-broken-list').on('click','.fr-fix-post', function(e){
        e.preventDefault();
        const $btn = $(this), postId = $btn.data('post');
        const originalText = $btn.text();
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Corrigindo...');
        
        $.post(FACIROI18N.ajaxUrl, { action:'faciro_settings_fix_broken_post', _ajax_nonce: FACIROI18N.nonceFixBroken, post_id: postId })
        .done(function(resp){ 
            if(resp && resp.success){ 
                $btn.html('✅ Corrigido');
                $btn.addClass('fr-fixed');
                showNotification('Imagem corrigida com sucesso!', 'success');
                setTimeout(() => {
                    $btn.closest('li').fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 1500);
            } else { 
                $btn.html('❌ Erro');
                $btn.addClass('fr-error');
                showNotification('Erro ao corrigir imagem: ' + (resp.data?.message || 'Erro desconhecido'), 'error');
                setTimeout(() => {
                    $btn.html(originalText);
                    $btn.removeClass('fr-error');
                    $btn.prop('disabled', false);
                }, 2000);
            } 
        })
        .fail(function(){ 
            $btn.html('❌ Erro');
            $btn.addClass('fr-error');
            showNotification('Erro de conexão ao corrigir imagem.', 'error');
            setTimeout(() => {
                $btn.html(originalText);
                $btn.removeClass('fr-error');
                $btn.prop('disabled', false);
            }, 2000);
        });
    });
    
    // Sitemap generation functionality
    $('#faciro-generate-sitemaps').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const $status = $('#faciro-sitemap-status');
        
        if ($btn.prop('disabled')) {
            return;
        }
        
        $btn.prop('disabled', true);
        addLoadingAnimation($btn);
        $status.html('<span class="fr-preparing">⏳ Regenerando sitemaps...</span>').show();
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_generate_sitemaps',
            _ajax_nonce: FACIROI18N.nonceGenerateSitemaps
        })
        .done(function(resp) {
            if (resp && resp.success) {
                $status.html('<span class="fr-completed">✅ Sitemaps regenerados com sucesso!</span>');
                showNotification('Sitemaps regenerados com sucesso!', 'success');
            } else {
                $status.html('<span class="fr-error">❌ Erro: ' + (resp.data?.message || 'Erro desconhecido') + '</span>');
                showNotification('Erro ao regenerar sitemaps: ' + (resp.data?.message || 'Erro desconhecido'), 'error');
            }
        })
        .fail(function() {
            $status.html('<span class="fr-error">❌ Erro de conexão</span>');
            showNotification('Erro de conexão ao gerar sitemaps.', 'error');
        })
        .always(function() {
            removeLoadingAnimation($btn);
            $btn.prop('disabled', false);
        });
    });
    
    // Debug sitemaps functionality
    $('#faciro-debug-sitemaps').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const $debugInfo = $('#faciro-debug-info');
        
        if ($btn.prop('disabled')) {
            return;
        }
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Debugging...');
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_debug_sitemaps'
        })
        .done(function(resp) {
            if (resp && resp.success) {
                $debugInfo.html('<pre>' + JSON.stringify(resp.data, null, 2) + '</pre>').show();
                showNotification('Debug information loaded!', 'success');
            } else {
                $debugInfo.html('<p style="color: red;">Error loading debug information</p>').show();
                showNotification('Error loading debug information', 'error');
            }
        })
        .fail(function() {
            $debugInfo.html('<p style="color: red;">Connection error</p>').show();
            showNotification('Connection error', 'error');
        })
        .always(function() {
            $btn.html('Debug Sitemaps');
            $btn.prop('disabled', false);
        });
    });
    
    // Flush automático - não é mais necessário botão manual
    // O flush acontece automaticamente ao salvar opções de sitemap
    
    // Test URLs functionality
    $('#faciro-test-urls').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        
        if ($btn.prop('disabled')) {
            return;
        }
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Testing...');
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_test_sitemap_urls'
        })
        .done(function(resp) {
            if (resp && resp.success) {
                let html = '<h4>URL Test Results:</h4>';
                for (const [name, result] of Object.entries(resp.data)) {
                    const statusClass = result.status === 'success' ? 'color: green;' : 'color: red;';
                    html += `<div style="margin: 5px 0;"><strong>${name}:</strong> <span style="${statusClass}">${result.message}</span> - <a href="${result.url}" target="_blank">${result.url}</a></div>`;
                }
                $('#faciro-debug-info').html(html).show();
                showNotification('URL test completed!', 'success');
            } else {
                showNotification('Error testing URLs: ' + (resp.data?.message || 'Unknown error'), 'error');
            }
        })
        .fail(function() {
            showNotification('Connection error', 'error');
        })
        .always(function() {
            $btn.html('Test URLs');
            $btn.prop('disabled', false);
        });
    });
    
    // Test template redirect functionality
    $('#faciro-test-template').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        
        if ($btn.prop('disabled')) {
            return;
        }
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Testing...');
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_test_template_redirect'
        })
        .done(function(resp) {
            if (resp && resp.success) {
                let html = '<h4>Template Redirect Test:</h4>';
                html += `<div><strong>Status:</strong> <span style="color: ${resp.data.status === 'success' ? 'green' : 'red'};">${resp.data.status}</span></div>`;
                html += `<div><strong>Message:</strong> ${resp.data.message}</div>`;
                if (resp.data.content_length) {
                    html += `<div><strong>Content Length:</strong> ${resp.data.content_length} bytes</div>`;
                }
                if (resp.data.content_preview) {
                    html += `<div><strong>Content Preview:</strong><br><pre style="background: #f0f0f0; padding: 10px; border-radius: 4px; font-size: 11px; overflow-x: auto;">${resp.data.content_preview}</pre></div>`;
                }
                $('#faciro-debug-info').html(html).show();
                showNotification('Template test completed!', 'success');
            } else {
                showNotification('Error testing template: ' + (resp.data?.message || 'Unknown error'), 'error');
            }
        })
        .fail(function() {
            showNotification('Connection error', 'error');
        })
        .always(function() {
            $btn.html('Test Template');
            $btn.prop('disabled', false);
        });
    });
    
    // Debug generation functionality
    $('#faciro-debug-generation').on('click', function(e) {
        e.preventDefault();
        const $btn = $(this);
        
        if ($btn.prop('disabled')) {
            return;
        }
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Debugging...');
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_debug_sitemap_generation'
        })
        .done(function(resp) {
            if (resp && resp.success) {
                let html = '<h4>Debug Generation Results:</h4>';
                html += `<div><strong>Sitemap Enabled:</strong> ${resp.data.sitemap_enabled}</div>`;
                html += `<div><strong>Directory:</strong> ${resp.data.sitemap_dir}</div>`;
                html += `<div><strong>Directory Exists:</strong> ${resp.data.sitemap_dir_exists}</div>`;
                html += `<div><strong>Directory Writable:</strong> ${resp.data.sitemap_dir_writable}</div>`;
                html += `<div><strong>Files:</strong> ${JSON.stringify(resp.data.sitemap_files)}</div>`;
                html += `<div><strong>Index Generated:</strong> ${resp.data.sitemap_index_generated}</div>`;
                html += `<div><strong>Index File Exists:</strong> ${resp.data.sitemap_index_file_exists}</div>`;
                if (resp.data.sitemap_index_file_content) {
                    html += `<div><strong>Index Content:</strong><br><pre style="background: #f0f0f0; padding: 10px; border-radius: 4px; font-size: 11px; overflow-x: auto;">${resp.data.sitemap_index_file_content}</pre></div>`;
                }
                $('#faciro-debug-info').html(html).show();
                showNotification('Debug generation completed!', 'success');
            } else {
                let html = '<h4>Debug Generation Error:</h4>';
                if (resp.data.error) {
                    html += `<div style="color: red;"><strong>Error:</strong> ${resp.data.error}</div>`;
                }
                if (resp.data.error_trace) {
                    html += `<div><strong>Trace:</strong><br><pre style="background: #f0f0f0; padding: 10px; border-radius: 4px; font-size: 11px; overflow-x: auto;">${resp.data.error_trace}</pre></div>`;
                }
                $('#faciro-debug-info').html(html).show();
                showNotification('Debug generation failed!', 'error');
            }
        })
        .fail(function() {
            showNotification('Connection error', 'error');
        })
        .always(function() {
            $btn.html('Debug Generation');
            $btn.prop('disabled', false);
        });
    });

    // Sitemap dependent options visibility control
    function toggleSitemapDependentOptions() {
        const $sitemapEnabled = $('#faciro_sitemap_enabled');
        const $dependentOptions = $('.fr-sitemap-dependent');
        
        if ($sitemapEnabled.length && $dependentOptions.length) {
            function updateVisibility() {
                if ($sitemapEnabled.is(':checked')) {
                    $dependentOptions.slideDown(300);
                } else {
                    $dependentOptions.slideUp(300);
                }
            }
            
            // Initial state - check if sitemap is enabled
            if ($sitemapEnabled.is(':checked')) {
                $dependentOptions.show();
            } else {
                $dependentOptions.hide();
            }
            
            // Listen for changes
            $sitemapEnabled.on('change', updateVisibility);
        }
    }
    
    // Initialize sitemap dependent options control when document is ready
    $(document).ready(function() {
        toggleSitemapDependentOptions();
    });
    
    // Minimize/Expand section functionality
    function initMinimizeFunctionality() {
        // Event delegation for minimize buttons
        $(document).off('click', '.fr-minimize-btn').on('click', '.fr-minimize-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $btn = $(this);
            const sectionId = $btn.data('section');
            const $content = $('#' + sectionId + '-content');
            
            if ($content.length === 0) {
                return;
            }
            
            if ($content.hasClass('minimized')) {
                // Expand section
                $content.removeClass('minimized');
                $btn.removeClass('minimized');
                $btn.text('−');
                localStorage.setItem('fr_section_' + sectionId, 'expanded');
            } else {
                // Minimize section
                $content.addClass('minimized');
                $btn.addClass('minimized');
                $btn.text('+');
                localStorage.setItem('fr_section_' + sectionId, 'minimized');
        }
    });
    
    // Remove individual broken link
    $('#fr-broken-links-list').off('click', '.fr-remove-broken-link').on('click', '.fr-remove-broken-link', function(e) {
        e.preventDefault();
        const $btn = $(this);
        const linkData = $btn.data('link');
        const originalText = $btn.text();
        
        // Validate linkData before sending
        if (!linkData || typeof linkData !== 'object') {
            showNotification('Dados do link inválidos', 'error');
            return;
        }
        
        $btn.prop('disabled', true);
        $btn.html('⏳ Removendo...');
        
        $.post(FACIROI18N.ajaxUrl, {
            action: 'faciro_settings_remove_broken_link',
            _ajax_nonce: FACIROI18N.nonceRemoveBrokenLink,
            link_data: JSON.stringify(linkData)
        })
        .done(function(resp) {
            if (resp && resp.success) {
                $btn.html('✅ Removido');
                $btn.addClass('fr-fixed');
                showNotification('Link quebrado removido com sucesso!', 'success');
                setTimeout(() => {
                    $btn.closest('li').fadeOut(300, function() {
                        $(this).remove();
                    });
                }, 1500);
            } else {
                $btn.html('❌ Erro');
                $btn.addClass('fr-error');
                showNotification('Erro ao remover link: ' + (resp.data?.message || 'Erro desconhecido'), 'error');
                setTimeout(() => {
                    $btn.html(originalText);
                    $btn.removeClass('fr-error');
                    $btn.prop('disabled', false);
                }, 2000);
            }
        })
        .fail(function() {
            $btn.html('❌ Erro');
            $btn.addClass('fr-error');
            showNotification('Erro de conexão ao remover link.', 'error');
            setTimeout(() => {
                $btn.html(originalText);
                $btn.removeClass('fr-error');
                $btn.prop('disabled', false);
            }, 2000);
        });
    });
        
        // Initialize section states - all minimized by default
        $('.fr-minimize-btn').each(function() {
            const $btn = $(this);
            const sectionId = $btn.data('section');
            const $content = $('#' + sectionId + '-content');
            const savedState = localStorage.getItem('fr_section_' + sectionId);
            
            // If no saved state exists, minimize by default
            if (savedState === null) {
                $content.addClass('minimized');
                $btn.addClass('minimized');
                $btn.text('+');
                localStorage.setItem('fr_section_' + sectionId, 'minimized');
            } else if (savedState === 'minimized') {
                $content.addClass('minimized');
                $btn.addClass('minimized');
                $btn.text('+');
            }
            // If savedState === 'expanded', leave as is (expanded)
        });
    }
    
    // Initialize when document is ready
    $(document).ready(function() {
        initMinimizeFunctionality();
    });
    
    // Also initialize after a short delay to ensure all elements are loaded
    setTimeout(function() {
        initMinimizeFunctionality();
    }, 500);
    
    // 404 Monitor functionality
    let current404Page = 1;
    let total404Pages = 1;
    
    function load404Logs(page = 1) {
        $('#fr-404-monitor-loading').show();
        $('#fr-404-monitor-list').empty();
        
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_get_404_logs',
                nonce: FACIROI18N.nonce,
                page: page,
                per_page: 20
            },
            success: function(response) {
                $('#fr-404-monitor-loading').hide();
                
                if (response.success) {
                    display404Logs(response.data.logs);
                    update404Pagination(response.data);
                    update404Stats(response.data);
                } else {
                    showNotification('Erro ao carregar logs de 404: ' + response.data.message, 'error');
                }
            },
            error: function() {
                $('#fr-404-monitor-loading').hide();
                showNotification('Erro ao carregar logs de 404', 'error');
            }
        });
    }
    
    // Monta um item de log como nós do DOM: valores vindos de visitantes entram só como texto
    function frLogContent(url, details, $action) {
        const $details = $('<div class="fr-404-log-details">');
        details.forEach(function(detail) {
            $('<div class="fr-404-log-detail">').append($('<strong>').text(detail.label + ':'), ' ', $('<span>').text(detail.value)).appendTo($details);
        });
        return [$('<div class="fr-404-log-url">').text(url), $details, $('<div class="fr-404-log-actions">').append($action)];
    }

    function display404Logs(logs) {
        const $list = $('#fr-404-monitor-list');
        $list.empty();
        
        if (logs.length === 0) {
            $list.html('<div class="fr-no-items">ℹ️ Nenhum erro 404 encontrado.</div>');
            return;
        }
        
        logs.forEach(function(log) {
            const $item = $('<div class="fr-404-log-item"></div>');
            
            const details = [
                { label: 'Data/Hora', value: log.formatted_time },
                { label: 'Acessos', value: log.count },
                { label: 'Referer', value: log.referer || 'N/A' }
            ];
            
            $item.append(frLogContent(log.url, details, $('<button type="button" class="button button-small fr-delete-404-log">').attr('data-log-id', log.id).text('Deletar')));

            $list.append($item);
        });
    }
    
    function update404Pagination(data) {
        current404Page = data.page;
        total404Pages = data.total_pages;
        
        const $pagination = $('#fr-404-monitor-pagination');
        
        if (data.total_pages <= 1) {
            $pagination.hide();
            return;
        }
        
        $pagination.show();
        
        const start = ((data.page - 1) * data.per_page) + 1;
        const end = Math.min(data.page * data.per_page, data.total);
        
        $('#fr-404-monitor-pagination-info').text(
            `Mostrando ${start}-${end} de ${data.total} registros`
        );
        
        const $buttons = $('#fr-404-monitor-pagination-buttons');
        $buttons.empty();
        
        if (data.page > 1) {
            $buttons.append(`<button class="button fr-404-prev-page">Anterior</button>`);
        }
        
        if (data.page < data.total_pages) {
            $buttons.append(`<button class="button fr-404-next-page">Próxima</button>`);
        }
    }
    
    function update404Stats(data) {
        if (data.stats) {
            $('#fr-404-total').text(data.stats.total || 0);
            $('#fr-404-today').text(data.stats.today || 0);
            $('#fr-404-week').text(data.stats.week || 0);
            $('#fr-404-month').text(data.stats.month || 0);
            $('#fr-404-monitor-stats').show();
        }
    }
    
    
    // Event handlers for 404 Monitor
    $(document).on('click', '#fr-404-monitor-refresh', function() {
        load404Logs(current404Page);
    });
    
    // Handle 404 Monitor settings save
    $(document).on('click', '#faciro-404-save-settings', function() {
        const isEnabled = $('#faciro-404-monitor-enabled').is(':checked');
        const $button = $(this);
        const $status = $('#faciro-404-settings-status');
        const originalText = $button.text();
        
        
        // Disable button and show loading state
        $button.prop('disabled', true).text('Salvando...');
        $status.text('');
        
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_save_404_settings',
                nonce: FACIROI18N.nonce404Settings,
                enabled: isEnabled ? 1 : 0
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $status.text('✓ Configuração salva').css('color', '#28a745');
                    showNotification(response.data.message, 'success');
                } else {
                    $status.text('✗ Erro ao salvar').css('color', '#dc3545');
                    showNotification('Erro ao salvar configuração: ' + response.data, 'error');
                }
            },
            error: function(xhr, status, error) {
                $status.text('✗ Erro de conexão').css('color', '#dc3545');
                showNotification('Erro de conexão ao salvar configuração', 'error');
            },
            complete: function() {
                // Re-enable button
                $button.prop('disabled', false).text(originalText);
                
                // Clear status after 3 seconds
                setTimeout(function() {
                    $status.text('').css('color', '#6c757d');
                }, 3000);
            }
        });
    });
    
    $(document).on('click', '#fr-404-monitor-clear', function() {
        if (!confirm('Tem certeza que deseja limpar todos os logs de 404?')) {
            return;
        }
        
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_clear_404_logs',
                nonce: FACIROI18N.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotification('Logs de 404 limpos com sucesso!', 'success');
                    load404Logs(1);
                } else {
                    showNotification('Erro ao limpar logs: ' + response.data.message, 'error');
                }
            },
            error: function() {
                showNotification('Erro ao limpar logs de 404', 'error');
            }
        });
    });
    
    $(document).on('click', '.fr-delete-404-log', function() {
        const logId = $(this).data('log-id');
        
        if (!confirm('Tem certeza que deseja deletar este log?')) {
            return;
        }
        
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_delete_404_log',
                nonce: FACIROI18N.nonce,
                log_id: logId
            },
            success: function(response) {
                if (response.success) {
                    showNotification('Log deletado com sucesso!', 'success');
                    load404Logs(current404Page);
                } else {
                    showNotification('Erro ao deletar log: ' + response.data.message, 'error');
                }
            },
            error: function() {
                showNotification('Erro ao deletar log', 'error');
            }
        });
    });
    
    $(document).on('click', '.fr-404-prev-page', function() {
        if (current404Page > 1) {
            load404Logs(current404Page - 1);
        }
    });
    
    $(document).on('click', '.fr-404-next-page', function() {
        if (current404Page < total404Pages) {
            load404Logs(current404Page + 1);
        }
    });
    
    // Load 404 logs automatically when the 404 Monitor page is loaded
    if (window.location.href.indexOf('facilitated-routines-404-monitor') !== -1) {
        $(document).ready(function() {
            load404Logs(1);
        });
    }
    
    // IA Track functionality
    $(document).on('click', '#faciro-ia-track-save-settings', function() {
        const $button = $(this);
        const $status = $('#faciro-ia-track-settings-status');
        const originalText = $button.text();
        const isEnabled = $('#faciro-ia-track-enabled').is(':checked');
        
        // Disable button and show loading
        $button.prop('disabled', true).text('Salvando...');
        $status.text('Salvando...').css('color', '#6c757d');
        
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_ia_track_save_settings',
                nonce: FACIROI18N.nonceIATrackSettings,
                enabled: isEnabled ? 1 : 0
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    $status.text('✓ Configuração salva').css('color', '#28a745');
                    showNotification('Configurações do IA Track salvas com sucesso!', 'success');
                    
                    // Show/hide stats based on enabled status
                    if (isEnabled) {
                        $('#faciro-ia-track-stats').show();
                        $('#faciro-ia-track-disabled').hide();
                        loadIATrackData();
                    } else {
                        $('#faciro-ia-track-stats').hide();
                        $('#faciro-ia-track-disabled').show();
                    }
                } else {
                    $status.text('✗ Erro ao salvar').css('color', '#dc3545');
                    showNotification('Erro ao salvar configurações do IA Track', 'error');
                }
            },
            error: function(xhr, status, error) {
                $status.text('✗ Erro de conexão').css('color', '#dc3545');
                showNotification('Erro de conexão ao salvar configuração do IA Track', 'error');
            },
            complete: function() {
                // Re-enable button
                $button.prop('disabled', false).text(originalText);
                
                // Clear status after 3 seconds
                setTimeout(function() {
                    $status.text('').css('color', '#6c757d');
                }, 3000);
            }
        });
    });
    
    function loadIATrackData() {
        // Load stats
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_ia_track_get_stats',
                nonce: FACIROI18N.nonceIATrackSettings
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    displayIATrackStats(response.data);
                }
            },
            error: function() {
                showNotification('Erro ao carregar dados do IA Track.', 'error');
            }
        });
        
        // Load recent visits
        $.ajax({
            url: FACIROI18N.ajaxUrl,
            type: 'POST',
            data: {
                action: 'faciro_ia_track_get_recent_visits',
                nonce: FACIROI18N.nonceIATrackSettings
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    displayRecentIATrackVisits(response.data.recent_visits);
                }
            },
            error: function() {
                showNotification('Erro ao carregar visitas recentes do IA Track.', 'error');
            }
        });
    }
    
    function displayIATrackStats(data) {
        $('#faciro-ia-total-visits').text(data.total_visits || 0);
        $('#faciro-ia-today-visits').text(data.today_visits || 0);
        $('#faciro-ia-week-visits').text(data.week_visits || 0);
        $('#faciro-ia-month-visits').text(data.month_visits || 0);
        
        // Display platform stats
        const $platforms = $('#faciro-ia-platform-stats').empty();
        if (data.platform_stats && data.platform_stats.length > 0) {
            data.platform_stats.forEach(function(stat) {
                $('<div class="fr-stat-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">')
                    .append($('<div class="fr-stat-number">').text(stat.count), $('<div class="fr-stat-label">').text(stat.platform))
                    .appendTo($platforms);
            });
        } else {
            $platforms.append(frNoVisits());
        }
    }

    function frNoVisits() {
        return $('<p style="text-align: center; color: #6c757d; padding: 20px;">').text('Nenhuma visita de IA registrada ainda.');
    }

    function displayRecentIATrackVisits(visits) {
        const $list = $('#faciro-ia-recent-visits').empty();
        if (!visits || visits.length === 0) {
            $list.append(frNoVisits());
            return;
        }
        visits.forEach(function(visit) {
            const isHttp = /^https?:\/\//i.test(visit.url);
            const $link = isHttp ? $('<a class="button button-small" target="_blank" rel="noopener noreferrer">').attr('href', visit.url).text('Ver URL') : $();
            $('<div class="fr-404-log-item">').append(frLogContent(visit.url, [
                { label: 'IA', value: visit.platform },
                { label: 'Referrer', value: visit.referrer || 'Direct' },
                { label: 'Data', value: visit.visit_date }
            ], $link)).appendTo($list);
        });
    }

    // Load IA Track data automatically when the IA Track page is loaded
    if (window.location.href.indexOf('facilitated-routines-ia-track') !== -1) {
        $(document).ready(function() {
            // Show/hide stats based on enabled status
            if ($('#faciro-ia-track-enabled').is(':checked')) {
                $('#faciro-ia-track-stats').show();
                $('#faciro-ia-track-disabled').hide();
                loadIATrackData();
            } else {
                $('#faciro-ia-track-stats').hide();
                $('#faciro-ia-track-disabled').show();
            }
        });
    }
    
    
});