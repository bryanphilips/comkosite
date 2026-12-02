<?php require_once __DIR__ . '/../partials/page-hero.php'; page_hero('Calendar of Events', 'Upcoming auctions, trade forums and networking sessions across the tea calendar.', '', 'homepg1'); ?>

<section class="wrap pad events-section">
  <!-- The calendar will be auto-rendered here -->
  <div id="events-root" class="events-container glassy"></div>
</section>

<!-- CSS + JS -->
<script defer src="<?= asset_url('/assets/js/events.js') ?>"></script>

<script>
document.addEventListener("DOMContentLoaded", () => {
  EventsCalendar.init({
    mount: '#events-root',
    dataUrl: '/assets/data/events.json'
  });
});
</script>