<!-- admin/includes/footer.php - Admin Footer -->
        </div>
    </div>
</div>

<!-- Bootstrap 5 Bundle JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Main Engine JS -->
<script src="../assets/js/main.js"></script>
<script>
function toggleAdminSidebar(forcedState) {
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar) return;

    const isMobile = window.innerWidth < 992;

    if (isMobile) {
        if (typeof forcedState === 'boolean') {
            if (forcedState) {
                sidebar.classList.add('show-sidebar');
                if (backdrop) backdrop.classList.add('active');
            } else {
                sidebar.classList.remove('show-sidebar');
                if (backdrop) backdrop.classList.remove('active');
            }
        } else {
            const willShow = !sidebar.classList.contains('show-sidebar');
            sidebar.classList.toggle('show-sidebar');
            if (backdrop) {
                if (willShow) backdrop.classList.add('active');
                else backdrop.classList.remove('active');
            }
        }
    } else {
        // Desktop Collapse
        if (typeof forcedState === 'boolean') {
            if (forcedState) sidebar.classList.remove('collapsed-desktop');
            else sidebar.classList.add('collapsed-desktop');
        } else {
            sidebar.classList.toggle('collapsed-desktop');
        }
    }
}

// Auto close on window resize to desktop
window.addEventListener('resize', () => {
    if (window.innerWidth >= 992) {
        const backdrop = document.getElementById('sidebarBackdrop');
        const sidebar = document.getElementById('adminSidebar');
        if (backdrop) backdrop.classList.remove('active');
        if (sidebar) sidebar.classList.remove('show-sidebar');
    }
});
</script>
</body>
</html>
