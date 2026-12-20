require('@fortawesome/fontawesome-free/js/all.js');
require('bootstrap');
const WOW = require('wowjs');

$(function($){
    let message = $('.toast');
    if (message.length) {
        message.toast({
            'autohide': false
        }).toast('show');
        message.find('.flash-close').click(function(){
            message.toast('dispose');
            message.closest('.site-toast-backdrop').remove();
        });
    }

    window.wow = new WOW.WOW({ live: false });
    window.wow.init();

    tinymce.init({
        selector: '.html-editor',
        license_key: 'gpl',
        images_upload_url: '/administrator/images/upload',
        images_file_types: 'jpg,jpeg,png',
        automatic_uploads: true,
        setup: function (editor) {
            editor.on('change', function () {
                editor.save();
            });
        },
        language: settings.language,
        plugins: 'image table code',
        toolbar_mode: 'wrap',
        toolbar:
            'undo redo ' +
            '| backcolor forecolor blocks fontfamily fontsize ' +
            '| bold italic underline ' +
            '| alignleft aligncenter alignjustify alignright' +
            '| allignment removeformat ' +
            '| table image ' +
            '| code ',

    });


    $(window).scroll(function () {
        if ($(this).scrollTop() > 200) {
            $('.back-to-top').fadeIn('slow');
        } else {
            $('.back-to-top').fadeOut('slow');
        }
    });

    $('.back-to-top').click(function () {
        $('html, body').animate({scrollTop: 0}, 1500, 'easeInOutExpo');
        return false;
    });

    (function () {
        'use strict'

        var forms = document.querySelectorAll('.needs-validation')

        Array.prototype.slice.call(forms)
            .forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    if (!form.checkValidity()) {
                        event.preventDefault();
                        event.stopPropagation();
                    }

                    form.classList.add('was-validated')
                }, false)
            })
    })()
});