<!-- End of Main Content -->

                <!-- Footer -->
                <footer class="sticky-footer bg-white">
                    <div class="container my-auto">
                        <div class="copyright text-center my-auto">
                            <span>Copyright &copy; Sistem MCU <?= date('Y') ?></span>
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
        <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="exampleModalLabel">Yakin untuk keluar?</h5>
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

        <!-- Page level custom scripts untuk Dashboard -->
        <script>
            // Pastikan Chart.js sudah dimuat sebelum menjalankan ini
            document.addEventListener('DOMContentLoaded', function() {
                // Cek apakah library Chart dan data dari window tersedia
                if (typeof Chart === 'undefined') {
                    console.error("Chart.js library is not loaded!");
                    return;
                }
                if (!window.chartData) {
                    console.error("Chart data is not available!");
                    return;
                }

                // Set default style untuk Chart
                Chart.defaults.font.family = 'Nunito, -apple-system,system-ui,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif';
                Chart.defaults.color = '#858796';

                // --- Grafik Batang (Area Chart) ---
                const weeklyCtx = document.getElementById('weeklyChart');
                if (weeklyCtx) {
                    new Chart(weeklyCtx.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: window.chartData.weekly.labels,
                            datasets: [{
                                label: 'Jumlah Pemeriksaan',
                                data: window.chartData.weekly.data,
                                backgroundColor: 'rgba(78, 115, 223, 0.5)',
                                borderColor: 'rgba(78, 115, 223, 1)',
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: {
                                legend: {
                                    display: false
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                }
                            }
                        }
                    });
                }

                // --- Grafik Pie ---
                // Hanya buat grafik jika ada data
                if (window.chartData.pie.data.length > 0) {
                    const jenisCtx = document.getElementById('jenisPemeriksaanChart');
                    if (jenisCtx) {
                        new Chart(jenisCtx.getContext('2d'), {
                            type: 'doughnut',
                            data: {
                                labels: window.chartData.pie.labels,
                                datasets: [{
                                    data: window.chartData.pie.data,
                                    backgroundColor: ['#4e73df', '#1cc88a'],
                                    hoverBackgroundColor: ['#2e59d9', '#17a673'],
                                    hoverBorderColor: "rgba(234, 236, 244, 1)",
                                }],
                            },
                            options: {
                                maintainAspectRatio: false,
                                plugins: {
                                    legend: {
                                        display: false
                                    }
                                }
                            },
                        });
                    }
                } else {
                    // Jika tidak ada data, sembunyikan canvas dan tampilkan pesan
                    const chartContainer = document.getElementById('jenisPemeriksaanChart');
                    if (chartContainer) {
                        chartContainer.style.display = 'none'; // Sembunyikan canvas
                        const cardBody = chartContainer.closest('.card-body');
                        if(cardBody) {
                            const pesan = document.createElement('div');
                            pesan.className = 'text-center py-4';
                            pesan.innerHTML = '<p class="text-gray-500">Belum ada data jenis pemeriksaan.</p>';
                            cardBody.appendChild(pesan);
                        }
                    }
                }
            });
        </script>

</body>

</html>
