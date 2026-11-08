// assets/js/main.js — General Application Scripts

document.addEventListener('DOMContentLoaded', () => {
  // Live table search filtering across any table
  const searchInput = document.getElementById('tableSearchInput');
  const table = document.querySelector('table');

  if (searchInput && table) {
    searchInput.addEventListener('input', (e) => {
      const query = e.target.value.toLowerCase().trim();
      const rows = table.querySelectorAll('tbody tr');

      rows.forEach((row) => {
        const rowText = row.innerText.toLowerCase();
        if (rowText.includes(query)) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });
    });
  }

  // Dynamic attachment file input name display
  const fileInput = document.getElementById('attachment');
  const attachmentText = document.getElementById('attachmentText');

  if (fileInput && attachmentText) {
    fileInput.addEventListener('change', () => {
      if (fileInput.files && fileInput.files.length > 0) {
        attachmentText.textContent = fileInput.files[0].name;
        attachmentText.style.color = '#111827';
        attachmentText.style.fontWeight = '600';
      } else {
        attachmentText.textContent = 'Upload file';
        attachmentText.style.color = '#9ca3af';
        attachmentText.style.fontWeight = 'normal';
      }
    });
  }
});
