(function ($) {
    function preview(field, url) {
        field.find('input').val(url);
        const image = field.find('img');
        if (url) image.attr('src', url);
        else image.removeAttr('src');
        image.add(field.find('.spickle-remove')).prop('hidden', !url);
    }
    $(document).on('click', '.spickle-choose', function () {
        const field = $(this).closest('.spickle-media');
        const label = field.data('label');
        const frame = wp.media({
            title: 'Choose a ' + label,
            button: { text: 'Use this ' + label },
            library: { type: 'image' },
            multiple: false
        });
        frame.on('select', function () {
            preview(field, frame.state().get('selection').first().get('url'));
        });
        frame.open();
    }).on('click', '.spickle-remove', function () {
        preview($(this).closest('.spickle-media'), '');
    });
    $(document).ajaxSuccess(function (event, xhr, options) {
        if (typeof options.data !== 'string' || new URLSearchParams(options.data).get('action') !== 'add-tag') return;
        if (!xhr.responseXML || !xhr.responseXML.querySelector('term, taxonomy') || xhr.responseXML.querySelector('wp_error')) return;
        $('#addtag .spickle-media').each(function () { preview($(this), ''); });
    });
})(jQuery);
