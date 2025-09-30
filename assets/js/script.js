jQuery(document).ready(function($) {
    'use strict';
    
    let currentProductId = null;
    let currentVariationId = null;
    let uploadedImageUrl = null;
    let currentAddToCartButton = null;
    
    // Override default add to cart button behavior
    function initAddToCartInterception() {
        // For single product pages
        $('form.cart').off('submit').on('submit', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            const $form = $(this);
            currentAddToCartButton = $form.find('button[type="submit"]');
            currentProductId = $form.find('input[name="add-to-cart"]').val() || $form.find('button[name="add-to-cart"]').val();
            currentVariationId = $form.find('input[name="variation_id"]').val() || 0;
            
            // Show modal
            openModal();
            
            return false;
        });
        
        // For product listings (shop, category pages)
        $(document).on('click', '.add_to_cart_button:not(.product_type_variable)', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            currentAddToCartButton = $(this);
            currentProductId = $(this).data('product_id');
            currentVariationId = 0;
            
            // Show modal
            openModal();
            
            return false;
        });
    }
    
    // Open modal
    function openModal() {
        $('#custom-image-upload-modal').fadeIn(300);
        $('body').css('overflow', 'hidden');
        resetModal();
    }
    
    // Close modal
    function closeModal() {
        $('#custom-image-upload-modal').fadeOut(300);
        $('body').css('overflow', '');
        resetModal();
    }
    
    // Reset modal state
    function resetModal() {
        uploadedImageUrl = null;
        $('#upload-box').show();
        $('#image-preview').hide();
        $('#preview-img').attr('src', '');
        $('#custom-image-input').val('');
        $('.modal-loading').hide();
        $('.add-to-cart-btn').prop('disabled', false);
    }
    
    // Close modal on X click
    $('.modal-close, .cancel-btn').on('click', function() {
        closeModal();
    });
    
    // Close modal on overlay click
    $('.modal-overlay').on('click', function() {
        closeModal();
    });
    
    // Close modal on ESC key
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $('#custom-image-upload-modal').is(':visible')) {
            closeModal();
        }
    });
    
    // File input trigger
    $('#upload-box').on('click', function() {
        $('#custom-image-input').click();
    });
    
    // Handle file selection
    $('#custom-image-input').on('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            handleFileUpload(file);
        }
    });
    
    // Drag and drop functionality
    $('#upload-box').on('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).addClass('dragover');
    });
    
    $('#upload-box').on('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
    });
    
    $('#upload-box').on('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        $(this).removeClass('dragover');
        
        const files = e.originalEvent.dataTransfer.files;
        if (files.length > 0) {
            const file = files[0];
            if (file.type.startsWith('image/')) {
                $('#custom-image-input')[0].files = files;
                handleFileUpload(file);
            } else {
                alert(wcCustomImageUpload.messages.invalid_file);
            }
        }
    });
    
    // Handle file upload
    function handleFileUpload(file) {
        // Validate file type
        if (!file.type.startsWith('image/')) {
            alert(wcCustomImageUpload.messages.invalid_file);
            return;
        }
        
        // Validate file size (5MB)
        if (file.size > 5 * 1024 * 1024) {
            alert('Dosya boyutu çok büyük. Maksimum 5MB yükleyebilirsiniz.');
            return;
        }
        
        // Show loading
        $('.modal-loading').show();
        $('#upload-box').hide();
        
        // Prepare form data
        const formData = new FormData();
        formData.append('action', 'upload_product_image');
        formData.append('nonce', wcCustomImageUpload.nonce);
        formData.append('custom_image', file);
        
        // Upload via AJAX
        $.ajax({
            url: wcCustomImageUpload.ajax_url,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                $('.modal-loading').hide();
                
                if (response.success) {
                    uploadedImageUrl = response.data.url;
                    
                    // Show preview
                    $('#preview-img').attr('src', uploadedImageUrl);
                    $('#image-preview').show();
                } else {
                    alert(response.data.message || wcCustomImageUpload.messages.upload_error);
                    $('#upload-box').show();
                }
            },
            error: function() {
                $('.modal-loading').hide();
                alert(wcCustomImageUpload.messages.upload_error);
                $('#upload-box').show();
            }
        });
    }
    
    // Remove image
    $('.remove-image').on('click', function() {
        uploadedImageUrl = null;
        $('#image-preview').hide();
        $('#upload-box').show();
        $('#custom-image-input').val('');
    });
    
    // Add to cart with custom image
    $('.add-to-cart-btn').on('click', function() {
        if (!uploadedImageUrl) {
            alert(wcCustomImageUpload.messages.upload_required);
            return;
        }
        
        $('.add-to-cart-btn').prop('disabled', true);
        $('.modal-loading').show();
        
        // Prepare data
        const data = {
            action: 'wc_custom_add_to_cart',
            product_id: currentProductId,
            quantity: 1,
            custom_image_url: uploadedImageUrl,
            nonce: wcCustomImageUpload.nonce
        };
        
        if (currentVariationId && currentVariationId > 0) {
            data.variation_id = currentVariationId;
        }
        
        // Add to cart via AJAX
        $.ajax({
            url: wcCustomImageUpload.ajax_url,
            type: 'POST',
            data: data,
            success: function(response) {
                console.log('AJAX Response:', response);
                $('.modal-loading').hide();
                
                if (response && response.success) {
                    // Trigger cart fragments update
                    $(document.body).trigger('wc_fragment_refresh');
                    
                    if (response.data && response.data.fragments) {
                        $(document.body).trigger('added_to_cart', [response.data.fragments, response.data.cart_hash, currentAddToCartButton]);
                    }
                    
                    // Close modal
                    closeModal();
                    
                    // Show success message
                    const message = '<div class="woocommerce-message" role="alert">' +
                        'Ürün sepete eklendi. <a href="' + wcCustomImageUpload.cart_url + '" class="button wc-forward">Sepeti Görüntüle</a>' +
                        '</div>';
                    
                    if ($('.woocommerce-notices-wrapper').length) {
                        $('.woocommerce-notices-wrapper').first().html(message);
                    } else {
                        $('body').prepend('<div class="woocommerce-notices-wrapper">' + message + '</div>');
                    }
                    
                    // Scroll to top
                    $('html, body').animate({ scrollTop: 0 }, 300);
                } else {
                    const errorMsg = (response && response.data && response.data.message) 
                        ? response.data.message 
                        : 'Sepete eklenirken bir hata oluştu.';
                    alert(errorMsg);
                    $('.add-to-cart-btn').prop('disabled', false);
                }
            },
            error: function(xhr, status, error) {
                $('.modal-loading').hide();
                console.error('AJAX Error:', xhr.responseText);
                alert('Sepete eklenirken bir hata oluştu.');
                $('.add-to-cart-btn').prop('disabled', false);
            }
        });
    });
    
    // Initialize
    initAddToCartInterception();
    
    // Re-initialize after AJAX updates
    $(document.body).on('updated_cart_totals updated_checkout', function() {
        initAddToCartInterception();
    });
});
