    </main>

    <script src="<?php echo $base_url; ?>/assets/js/script.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/script.js') ?: time(); ?>"></script>
    <script>
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    </script>
</body>
</html>
