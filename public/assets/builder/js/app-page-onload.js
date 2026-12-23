$(function() {
    // popover
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    const popoverList = popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });

	// perfect scroll bar
	$('.ps').each(function(k,v) {
		new PerfectScrollbar(v, {
			wheelPropagation: false
		});
	})

	// spinner
	document.querySelectorAll('.view-loader').forEach((loader) => loader.classList.add('d-none'));
})
