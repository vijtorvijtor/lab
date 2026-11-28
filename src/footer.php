<?php
$jsFile = __DIR__ . '/js/scripts.js';
$jsVer = (file_exists($jsFile) ? filemtime($jsFile) : time()) . '_' . uniqid();
?>
</div>
<footer class="text-center mt-5 mb-3 text-muted small">
    Sistema de Gestión Óptica &copy; 2026
</footer>
<script src="js/scripts.js?v=<?php echo $jsVer; ?>"></script>
</body>
</html>
