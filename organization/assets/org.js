// v67 Organizations: the Print receipt button (inline scripts are not allowed by the page's security policy).
document.addEventListener('click', function (e) {
  if (e.target.closest('[data-org-print]')) { e.preventDefault(); window.print(); }
});
