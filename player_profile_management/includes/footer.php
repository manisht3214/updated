            </div>
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->

    <footer class="main-footer">
        <div class="footer-credit">
            <b>Player Profile Management System</b> &ndash; Developed by IT Directorate. Contact no. 01-5979305
        </div>
        <div class="footer-copyright">
            <b>&copy; <?= date('Y') ?> Army HQ, Bhadrakali</b>
        </div>
   </footer>

</div>
<!-- ./wrapper -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script src="<?= $basePath ?>assets/js/app.js?v=<?= (int)filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>

<!-- Nepali Date Picker -->
<script src="<?= $basePath ?>assets/js/nepaliDatePicker.min.js"></script>

<script>
$(document).ready(function () {
    $(".date-picker").nepaliDatePicker({
        dateFormat: "%y-%m-%d",
        closeOnDateSelect: true
    });
});
</script>

<?php if (!empty($profileDataPage)): ?>
    <script src="<?= $basePath ?>assets/js/profile.js"></script>
<?php endif; ?>

<?php if (($navActive ?? '') === 'index'): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script src="<?= $basePath ?>assets/js/dashboard.js"></script>
<?php endif; ?>

</body>
</html>
