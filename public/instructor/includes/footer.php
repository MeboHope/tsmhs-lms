    </div><!-- /content-area -->
</div><!-- /main-content -->
</div><!-- /page-wrapper -->

<!-- ✅ Footer sits BELOW main-content, outside page-wrapper -->
<footer class="page-footer">
    <span>
        &copy; <?php echo date('Y'); ?> TSMHS Medical College LMS.
        All rights reserved.
    </span>
    <div class="footer-links">
        <a href="help.php">Help</a>
        <a href="privacy.php">Privacy</a>
        <a href="contact.php">Contact</a>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
}

function openSidebar() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('sidebarOverlay').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeSidebar();
});

document.querySelectorAll('.sidebar .nav-link').forEach(link => {
    link.addEventListener('click', () => {
        if (window.innerWidth <= 768) closeSidebar();
    });
});
</script>
</body>
</html>