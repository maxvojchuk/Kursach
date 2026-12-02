</main>
<footer class="border-top py-3">
    <div class="container text-muted small">
        Автоматизована система складу
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (isset($pageExternalScripts) && is_array($pageExternalScripts)): ?>
    <?php foreach ($pageExternalScripts as $externalScript): ?>
        <script src="<?= htmlspecialchars($externalScript, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
<?php if (isset($pageScript)): ?>
    <script src="<?= htmlspecialchars($pageScript, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php endif; ?>
</body>
</html>
