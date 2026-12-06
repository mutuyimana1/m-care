<!-- Vendor -->
<!-- jQuery is loaded once in inc/links.php; avoid downloading and replacing it again here. -->
<script src="assets/vendor/jquery-browser-mobile/jquery.browser.mobile.js"></script>
<script src="assets/vendor/bootstrap/js/bootstrap.js"></script>
<?php if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'alert_details.php'): ?>
<script src="assets/vendor/nanoscroller/nanoscroller.js"></script>
<script src="assets/javascripts/theme.js"></script>
<?php else: ?>
<script src="assets/vendor/nanoscroller/nanoscroller.js"></script>
<script src="assets/vendor/bootstrap-datepicker/js/bootstrap-datepicker.js"></script>
<script src="assets/vendor/magnific-popup/magnific-popup.js"></script>
<script src="assets/vendor/jquery-placeholder/jquery.placeholder.js"></script>
<script src="assets/vendor/jquery-ui/js/jquery-ui-1.10.4.custom.js"></script>
<script src="assets/vendor/jquery-ui-touch-punch/jquery.ui.touch-punch.js"></script>
<script src="assets/vendor/jquery-appear/jquery.appear.js"></script>
<script src="assets/vendor/bootstrap-multiselect/bootstrap-multiselect.js"></script>
<script src="assets/vendor/jquery-easypiechart/jquery.easypiechart.js"></script>
<script src="assets/vendor/flot/jquery.flot.js"></script>
<script src="assets/vendor/flot-tooltip/jquery.flot.tooltip.js"></script>
<script src="assets/vendor/flot/jquery.flot.pie.js"></script>
<script src="assets/vendor/flot/jquery.flot.categories.js"></script>
<script src="assets/vendor/flot/jquery.flot.resize.js"></script>
<script src="assets/vendor/jquery-sparkline/jquery.sparkline.js"></script>
<script src="assets/vendor/raphael/raphael.js"></script>
<script src="assets/vendor/morris/morris.js"></script>
<script src="assets/vendor/gauge/gauge.js"></script>
<script src="assets/vendor/snap-svg/snap.svg.js"></script>
<script src="assets/vendor/liquid-meter/liquid.meter.js"></script>
<script src="assets/vendor/jqvmap/jquery.vmap.js"></script>
<script src="assets/vendor/jqvmap/data/jquery.vmap.sampledata.js"></script>
<script src="assets/vendor/jqvmap/maps/jquery.vmap.world.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.africa.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.asia.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.australia.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.europe.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.north-america.js"></script>
<script src="assets/vendor/jqvmap/maps/continents/jquery.vmap.south-america.js"></script>
<script src="assets/javascripts/theme.js"></script>
<script src="assets/vendor/select2/select2.js"></script>
<script src="assets/vendor/jquery-datatables/media/js/jquery.dataTables.js"></script>
<script src="assets/javascripts/tables/examples.datatables.default.js"></script>
<script src="assets/javascripts/ui-elements/examples.modals.js"></script>
<script src="assets/vendor/summernote/summernote.js"></script>
<script src="assets/javascripts/forms/examples.advanced.form.js"></script>
<script src="assets/vendor/jstree/jstree.js"></script>
<script src="assets/javascripts/theme.custom.js"></script>
<script src="assets/javascripts/theme.init.js"></script>
<script src="assets/javascripts/ui-elements/examples.treeview.js"></script>
<?php endif; ?>
<script src="assets/javascripts/mcare-i18n.js"></script>
<script>
$(document).ready(function() {
    if ($.fn.select2) $('.select2').select2();
    if ($.fn.datepicker) $('.datepicker').datepicker({ format: 'yyyy-mm-dd', autoclose: true });

    var csrfToken = <?php echo json_encode($_SESSION['csrf_token'] ?? ''); ?>;
    $('form').each(function() {
        if (($(this).attr('method') || 'get').toLowerCase() === 'post' && !$(this).find('input[name="_csrf"]').length) {
            $('<input>', { type: 'hidden', name: '_csrf', value: csrfToken }).appendTo(this);
        }
    });

    var currentPage = (window.location.pathname.split('/').pop() || 'home').replace(/\.php$/, '');
    $('.nav-main a[href]').each(function() {
        var linkPage = ($(this).attr('href') || '').split('?')[0].replace(/\.php$/, '');
        if (linkPage === currentPage) {
            $(this).closest('li').addClass('nav-active');
            $(this).parents('.nav-parent').addClass('nav-expanded nav-active');
        }
    });
});
</script>
</body>
</html>
