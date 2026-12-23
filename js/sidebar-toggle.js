// File: js/sidebar-toggle.js
document.addEventListener('DOMContentLoaded', function() {
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('accordionSidebar');
    
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            sidebar.classList.toggle('toggled');
            
            // Ubah ikon
            const icon = this.querySelector('i');
            if (sidebar.classList.contains('toggled')) {
                icon.classList.remove('fa-angle-double-left');
                icon.classList.add('fa-angle-double-right');
            } else {
                icon.classList.remove('fa-angle-double-right');
                icon.classList.add('fa-angle-double-left');
            }
            
            // Simpan state di localStorage
            if (sidebar.classList.contains('toggled')) {
                localStorage.setItem('sidebarToggled', 'true');
            } else {
                localStorage.setItem('sidebarToggled', 'false');
            }
        });
        
        // Load state dari localStorage
        if (localStorage.getItem('sidebarToggled') === 'true') {
            sidebar.classList.add('toggled');
            const icon = sidebarToggle.querySelector('i');
            icon.classList.remove('fa-angle-double-left');
            icon.classList.add('fa-angle-double-right');
        }
    }
});
