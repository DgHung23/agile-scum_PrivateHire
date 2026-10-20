// Shows only the journey fields that belong to the chosen service and time option.
(function () {
  var form = document.getElementById('journey-form');
  if (!form) return;
  var service = form.querySelector('[data-toggle-service]');
  var when = form.querySelector('[data-toggle-when]');

  function update() {
    var s = service.value;
    form.querySelectorAll('[data-show-for]').forEach(function (el) {
      el.style.display = el.getAttribute('data-show-for').split(' ').indexOf(s) >= 0 ? '' : 'none';
    });
    var asap = s !== 'daily_hire' && when && when.value === 'asap';
    form.querySelectorAll('[data-when="advance"]').forEach(function (el) {
      el.style.display = asap ? 'none' : '';
    });
  }
  service.addEventListener('change', update);
  if (when) when.addEventListener('change', update);
  update();
})();
