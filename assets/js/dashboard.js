// Dashboard specific functionality
document.addEventListener('DOMContentLoaded', function() {
    // Area Chart
    const areaCtx = document.getElementById('areaChart');
    if (areaCtx) {
        new Chart(areaCtx, {
            type: 'line',
            data: {
                labels: ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22', '23', '24', '25', '26', '27', '28', '29', '30'],
                datasets: [{
                    label: 'Jumlah Pemeriksaan',
                    lineTension: 0.3,
                    backgroundColor: 'rgba(67, 97, 238, 0.05)',
                    borderColor: 'rgba(67, 97, 238, 1)',
                    pointRadius: 3,
                    pointBackgroundColor: 'rgba(67, 97, 238, 1)',
                    pointBorderColor: 'rgba(67, 97, 238, 1)',
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: 'rgba(67, 97, 238, 1)',
                    pointHoverBorderColor: 'rgba(67, 97, 238, 1)',
                    pointHitRadius: 10,
                    pointBorderWidth: 2,
                    data: [5, 8, 6, 10, 12, 15, 14, 11, 9, 13, 16, 18, 20, 17, 15, 12, 14, 16, 19, 22, 20, 18, 15, 12, 10, 13, 16, 18, 20, 22],
                }],
            },
            options: {
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    }
                }
            }
        });
    }
    
    // Pie Chart
    const pieCtx = document.getElementById('pieChart');
    if (pieCtx) {
        new Chart(pieCtx, {
            type: 'doughnut',
            data: {
                labels: ['Aktif', 'Non-Aktif', 'Baru'],
                datasets: [{
                    data: [65, 15, 20],
                    backgroundColor: ['#4361ee', '#4cc9f0', '#f72585'],
                    hoverBackgroundColor: ['#3a56d4', '#43b5d8', '#e01a6c'],
                    hoverBorderColor: 'rgba(234, 236, 244, 1)',
                }],
            },
            options: {
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom'
                    }
                }
            },
        });
    }
    
    // Smooth animations for cards
    const statCards = document.querySelectorAll('.stat-card');
    statCards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-5px)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
    
    // Real-time clock
    function updateClock() {
        const now = new Date();
        const timeElement = document.getElementById('currentTime');
        if (timeElement) {
            timeElement.textContent = now.toLocaleTimeString();
        }
    }
    
    setInterval(updateClock, 1000);
    updateClock();
});
