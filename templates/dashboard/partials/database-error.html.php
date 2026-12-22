<section class="card db-error" role="alert">
    <h3>The database cannot be read</h3>
    <?php if ($connection['name'] === ''): ?>
        <p>Partitura reads the database through Doctrine, and this application has no connection of it. <code>composer require symfony/orm-pack</code> installs it; <code>DATABASE_URL</code> in <code>.env.local</code> says where the database is.</p>
    <?php else: ?>
        <p>Partitura reads the default connection of Doctrine, at the <code>DATABASE_URL</code> of the environment — the one the application uses. Check that the server is running and the address is right; <code>PARTITURA_DATABASE_VIEWER_CONNECTION</code> points the page at another connection of <code>doctrine.dbal</code>.</p>
    <?php endif ?>
    <pre><?= $this->e($error) ?></pre>
</section>
