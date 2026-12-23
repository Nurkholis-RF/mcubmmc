<?php
// =============================================================================
// FOOTER COMPONENT - ADMIN DASHBOARD
// =============================================================================
// File ini untuk menutup semua tag yang dibuka di header.php
?>

            </div>
            <!-- End of Main Content -->

            <!-- Footer -->
            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; Tim IT Bhina Migas <?= date('Y') ?></span>
                    </div>
                </div>
            </footer>
            <!-- End of Footer -->

        </div>
        <!-- End of Content Wrapper -->

    </div>
    <!-- End of Page Wrapper -->

    <!-- Scroll to Top Button-->
    <a class="scroll-to-top rounded" href="#page-top">
        <i class="fas fa-angle-up"></i>
    </a>

    <!-- Logout Modal-->
    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="logoutModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logoutModalLabel">Yakin untuk keluar?</h5>
                    <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">×</span>
                    </button>
                </div>
                <div class="modal-body">Pilih "Logout" di bawah jika Anda siap untuk mengakhiri sesi Anda.</div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Batal</button>
                    <a class="btn btn-primary" href="../logout.php">Logout</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap core JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery/jquery.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- Core plugin JavaScript-->
    <script src="../assets/sb-admin-2/vendor/jquery-easing/jquery.easing.min.js"></script>

    <!-- Custom scripts for all pages-->
    <script src="../assets/sb-admin-2/js/sb-admin-2.min.js"></script>

    <!-- Page level plugins -->
    <script src="../assets/sb-admin-2/vendor/chart.js/Chart.min.js"></script>

    <!-- Page level custom scripts -->
    <script src="../assets/sb-admin-2/js/demo/chart-area-demo.js"></script>
    <script src="../assets/sb-admin-2/js/demo/chart-pie-demo.js"></script>

    <!-- SweetAlert2 untuk notifikasi -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- DataTables (opsional, jika diperlukan) -->
    <script src="../assets/sb-admin-2/vendor/datatables/jquery.dataTables.min.js"></script>
    <script src="../assets/sb-admin-2/vendor/datatables/dataTables.bootstrap4.min.js"></script>

    <!-- Custom JavaScript untuk aplikasi -->
    <script>
    // =============================================================================
    // CUSTOM JAVASCRIPT FUNCTIONS
    // =============================================================================

    // Tooltip initialization
    $(function () {
        $('[data-toggle="tooltip"]').tooltip();
    });

    // Popover initialization
    $(function () {
        $('[data-toggle="popover"]').popover();
    });

    // Auto-dismiss alerts setelah 5 detik
    $(document).ready(function() {
        // Auto-dismiss alert
        setTimeout(function() {
            $('.alert:not(.alert-permanent)').fadeTo(500, 0).slideUp(500, function() {
                $(this).remove();
            });
        }, 5000);

        // Highlight menu aktif berdasarkan URL
        highlightActiveMenu();
        
        // Initialize DataTables jika ada
        initDataTables();
        
        // Konfirmasi untuk aksi berbahaya
        initConfirmations();
    });

    // Fungsi untuk highlight menu aktif
    function highlightActiveMenu() {
        const currentPage = window.location.pathname.split('/').pop();
        
        // Highlight menu utama
        $('.nav-link').each(function() {
            const href = $(this).attr('href');
            if (href === currentPage) {
                $(this).closest('.nav-item').addClass('active');
            }
        });
        
        // Highlight submenu di collapse
        $('.collapse-item').each(function() {
            const href = $(this).attr('href');
            if (href === currentPage) {
                $(this).addClass('active');
                // Buka parent collapse
                const collapse = $(this).closest('.collapse');
                collapse.addClass('show');
                // Update parent link
                collapse.prev('.nav-link').removeClass('collapsed').attr('aria-expanded', 'true');
            }
        });
    }

    // Fungsi untuk inisialisasi DataTables
    function initDataTables() {
        if ($.fn.DataTable.isDataTable('.data-table')) {
            $('.data-table').DataTable({
                "language": {
                    "url": "//cdn.datatables.net/plug-ins/1.10.25/i18n/Indonesian.json"
                },
                "pageLength": 10,
                "responsive": true,
                "autoWidth": false
            });
        }
    }

    // Fungsi untuk konfirmasi aksi berbahaya
    function initConfirmations() {
        // Konfirmasi delete
        $(document).on('click', '.confirm-delete', function(e) {
            e.preventDefault();
            const href = $(this).attr('href');
            const itemName = $(this).data('name') || 'item ini';
            
            Swal.fire({
                title: 'Apakah Anda yakin?',
                text: `Anda akan menghapus ${itemName}. Tindakan ini tidak dapat dibatalkan!`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#3085d6',
                confirmButtonText: 'Ya, hapus!',
                cancelButtonText: 'Batal',
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = href;
                }
            });
        });

        // Konfirmasi logout dari selain modal
        $(document).on('click', '.logout-confirm', function(e) {
            e.preventDefault();
            Swal.fire({
                title: 'Yakin untuk keluar?',
                text: 'Anda akan diarahkan ke halaman login.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, keluar',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = '../logout.php';
                }
            });
        });
    }

    // Fungsi untuk menampilkan loading spinner
    function showLoading() {
        Swal.fire({
            title: 'Memproses...',
            allowOutsideClick: false,
            showConfirmButton: false,
            willOpen: () => {
                Swal.showLoading();
            }
        });
    }

    // Fungsi untuk menampilkan notifikasi sukses
    function showSuccess(message) {
        Swal.fire({
            icon: 'success',
            title: 'Sukses!',
            text: message,
            timer: 3000,
            showConfirmButton: false
        });
    }

    // Fungsi untuk menampilkan notifikasi error
    function showError(message) {
        Swal.fire({
            icon: 'error',
            title: 'Error!',
            text: message,
            timer: 5000
        });
    }

    // Fungsi untuk validasi form
    function validateForm(formId) {
        const form = document.getElementById(formId);
        if (!form.checkValidity()) {
            form.classList.add('was-validated');
            return false;
        }
        return true;
    }

    // Fungsi untuk format tanggal Indonesia
    function formatDateID(dateString) {
        const date = new Date(dateString);
        const options = { 
            weekday: 'long', 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric' 
        };
        return date.toLocaleDateString('id-ID', options);
    }

    // Fungsi untuk format Rupiah
    function formatRupiah(angka) {
        const number_string = angka.toString().replace(/[^,\d]/g, ''),
            split = number_string.split(','),
            sisa = split[0].length % 3,
            rupiah = split[0].substr(0, sisa),
            ribuan = split[0].substr(sisa).match(/\d{3}/gi);

        if (ribuan) {
            const separator = sisa ? '.' : '';
            rupiah += separator + ribuan.join('.');
        }

        rupiah = split[1] !== undefined ? rupiah + ',' + split[1] : rupiah;
        return 'Rp ' + rupiah;
    }

    // =============================================================================
    // SIDEBAR TOGGLE FUNCTIONALITY
    // =============================================================================
    
    // Toggle sidebar
    $('#sidebarToggle').on('click', function(e) {
        e.preventDefault();
        $('body').toggleClass('sidebar-toggled');
        $('.sidebar').toggleClass('toggled');
        if ($('.sidebar').hasClass('toggled')) {
            $('.sidebar .collapse').collapse('hide');
        }
    });

    // Close sidebar when clicking outside on mobile
    $(document).on('click', function(e) {
        if ($(window).width() < 768) {
            if (!$('.sidebar').is(e.target) && $('.sidebar').has(e.target).length === 0 && 
                !$('#sidebarToggleTop').is(e.target) && $('#sidebarToggleTop').has(e.target).length === 0) {
                $('body').addClass('sidebar-toggled');
                $('.sidebar').addClass('toggled');
                $('.sidebar .collapse').collapse('hide');
            }
        }
    });

    // Prevent closing dropdown when clicking inside
    $(document).on('click', '.dropdown-menu', function(e) {
        e.stopPropagation();
    });

    // =============================================================================
    // AJAX HELPER FUNCTIONS
    // =============================================================================
    
    // Fungsi untuk AJAX request
    function ajaxRequest(url, method = 'GET', data = null) {
        return new Promise((resolve, reject) => {
            $.ajax({
                url: url,
                method: method,
                data: data,
                dataType: 'json',
                success: function(response) {
                    resolve(response);
                },
                error: function(xhr, status, error) {
                    reject(error);
                }
            });
        });
    }

    // Fungsi untuk load data dengan AJAX
    function loadData(url, targetElement) {
        showLoading();
        $.ajax({
            url: url,
            method: 'GET',
            success: function(data) {
                $(targetElement).html(data);
                Swal.close();
            },
            error: function() {
                showError('Gagal memuat data');
            }
        });
    }

    // =============================================================================
    // KEYBOARD SHORTCUTS
    // =============================================================================
    
    $(document).keydown(function(e) {
        // Ctrl + S untuk simpan
        if (e.ctrlKey && e.key === 's') {
            e.preventDefault();
            $('form:visible').find('button[type="submit"]').first().click();
        }
        
        // Ctrl + F untuk search
        if (e.ctrlKey && e.key === 'f') {
            e.preventDefault();
            $('input[type="search"]:visible').first().focus();
        }
        
        // Escape untuk close modal
        if (e.key === 'Escape') {
            $('.modal:visible').modal('hide');
        }
    });

    // =============================================================================
    // PRINT FUNCTIONALITY
    // =============================================================================
    
    // Fungsi untuk print page
    function printPage() {
        window.print();
    }

    // Fungsi untuk print element tertentu
    function printElement(elementId) {
        const printContent = document.getElementById(elementId).innerHTML;
        const originalContent = document.body.innerHTML;
        
        document.body.innerHTML = printContent;
        window.print();
        document.body.innerHTML = originalContent;
        window.location.reload();
    }

    // =============================================================================
    // FORM VALIDATION ENHANCEMENT
    // =============================================================================
    
    // Real-time validation
    $(document).on('blur', '.validate-input', function() {
        const input = $(this);
        const value = input.val().trim();
        const pattern = input.data('pattern');
        const minLength = input.data('min-length');
        const maxLength = input.data('max-length');
        
        let isValid = true;
        let errorMessage = '';
        
        // Required validation
        if (input.prop('required') && value === '') {
            isValid = false;
            errorMessage = 'Field ini wajib diisi';
        }
        
        // Pattern validation
        if (pattern && value !== '') {
            const regex = new RegExp(pattern);
            if (!regex.test(value)) {
                isValid = false;
                errorMessage = input.data('pattern-message') || 'Format tidak valid';
            }
        }
        
        // Length validation
        if (minLength && value.length < minLength) {
            isValid = false;
            errorMessage = `Minimal ${minLength} karakter`;
        }
        
        if (maxLength && value.length > maxLength) {
            isValid = false;
            errorMessage = `Maksimal ${maxLength} karakter`;
        }
        
        // Update UI
        if (isValid) {
            input.removeClass('is-invalid').addClass('is-valid');
            input.next('.invalid-feedback').remove();
        } else {
            input.removeClass('is-valid').addClass('is-invalid');
            if (!input.next('.invalid-feedback').length) {
                input.after(`<div class="invalid-feedback">${errorMessage}</div>`);
            }
        }
    });

    </script>

</body>
</html>
