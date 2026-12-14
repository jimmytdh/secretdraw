<?php $page = $page ?? 'admin'; $isAdmin = $page === 'admin' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['admin_id']); ?>
<?php if ($isAdmin): ?></main><?php endif; ?>
<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title">
  <form method="dialog">
    <div class="dialog-body">
      <div class="dialog-icon" data-c="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/></svg></div>
      <h2 id="confirm-title" data-c="title">Are you sure?</h2>
      <p data-c="message"></p>
    </div>
    <div class="dialog-foot">
      <button class="btn btn-quiet" value="cancel">Cancel</button>
      <button class="btn" value="ok" data-c="ok">Confirm</button>
    </div>
  </form>
</dialog>
</body>
</html>
