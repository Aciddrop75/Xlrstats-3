/*!
 * XLRstats : Real Time Player Stats (http://www.xlrstats.com)
 * (CC) BY-NC-SA 2005-2013, Mark Weirath, Özgür Uysal
 *
 * Licensed under the Creative Commons BY-NC-SA 3.0 License
 * Redistributions of files must retain the above copyright notice.
 *
 * @link          http://www.xlrstats.com
 * @license       Creative Commons BY-NC-SA 3.0 License (http://creativecommons.org/licenses/by-nc-sa/3.0/)
 * @package       app.Plugin.Dashboard.webroot.js
 * @since         XLRstats v3.0
 * @version       0.1
 */

/**********************************************
 * CakePHP 5 CSRF protection: send the token
 * (from the csrf-token meta tag) with every ajax request that changes data (x-editable, deletes, ...)
 **********************************************/
(function ($) {
    function csrfToken() {
        // The csrfToken cookie is HttpOnly, so the layout hands the token over in a meta tag
        return $('meta[name="csrf-token"]').attr('content') || '';
    }
    $.ajaxSetup({
        beforeSend: function (xhr, settings) {
            if (!/^(GET|HEAD|OPTIONS)$/i.test(settings.type || 'GET') && !settings.crossDomain) {
                xhr.setRequestHeader('X-CSRF-Token', csrfToken());
            }
        }
    });
})(jQuery);

$(document).ready(function() {
    /**********************************************
     * Adjust main-content height automatically
     **********************************************/
    var n=$(".main-content");
    n.css("min-height",$(window).height()-($(".top-navigation").height()+parseInt(n.css("padding-top"))*2+$("footer").outerHeight())+"px");
    $(window).resize(function(){
        n.css("min-height",$(window).height()-($(".top-navigation").height()+parseInt(n.css("padding-top"))*2+$("footer").outerHeight())+"px")
    });

    if($(".top-navigation").hasClass("navbar-fixed-top")){
        $(".wrap").css("padding","40px 0 0")
    }

    /**********************************************
     * Sidebar Navigation
     * (A mod for bootstrap accordion)
     * Credits: http://www.juvenpajares.com/custom-accordion-list-using-bootstrap-fw/
     **********************************************/
    $('.accordionMod').each(function(index) {
        var thisBox = $(this).children(),
            thisMainIndex = index + 1;
        $(this).attr('id', 'accordion' + thisMainIndex);
        thisBox.each(function(i) {
            var thisIndex = i + 1,
                thisParentIndex = thisMainIndex,
                thisMain = $(this).parent().attr('id'),
                thisTriggers = $(this).find('.accordion-toggle'),
                thisBoxes = $(this).find('.accordion-inner');
            $(this).addClass('accordion-group');
            thisBoxes.wrap('<div id=\"collapseBox' + thisParentIndex + '_' + thisIndex + '\" class=\"accordion-body collapse\" />');
            thisTriggers.wrap('<div class=\"accordion-heading\" />');
            thisTriggers.attr('data-toggle', 'collapse').attr('data-parent', '#' + thisMain).attr('data-target', '#collapseBox' + thisParentIndex + '_' + thisIndex);
        });
        $('.accordion-toggle').prepend('<span class=\"icon\" />');
        $('.accordionMod .accordion-toggle').click(function() {
            if ($(this).parent().parent().find('.accordion-body').is('.in')) {
                $(this).removeClass('current');
                $(this).find('.icon').removeClass('iconActive');
            } else {
                $(this).addClass('current');
                $(this).find('.icon').addClass('iconActive');
            }
            $(this).parent().parent().siblings().find('.accordion-toggle').removeClass('current');
            $(this).parent().parent().siblings().find('.accordion-toggle > .icon').removeClass('iconActive');
        });
    });

    /**********************************************
     * Inline editing (x-editable)
     *
     * Every link that carries data-url and data-pk is made editable, using its data-type. The id lists that
     * were kept here before missed options added later (allow_registration and the map options), so clicking
     * them did nothing (GitHub issue #3), and the server group name and description fields shared one id,
     * so only the first group could be edited.
     **********************************************/
    $('a[data-url][data-pk][data-type="text"]').editable();
    $('a[data-url][data-pk][data-type="select"]').editable({
        source: [
            {value: 1, text: 'Yes'},
            {value: 0, text: 'No'}
        ]
    });
});