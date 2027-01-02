// Small progressive-enhancement helpers for the storefront, in plain
// JavaScript: nothing here may depend on a script from another server.
// "Progressive enhancement" means that the page works without this file too; it
// only makes things more convenient. So every rule is also checked on the
// server: whatever runs in the browser can be changed or switched off there.
document.addEventListener('DOMContentLoaded', function () {
  // Confirm before removing a cart line item / other destructive actions.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('submit', function (e) {
      if (!confirm(el.dataset.confirm)) {
        e.preventDefault();
      }
    });
  });

  // Toggle bank-transfer/invoice details visibility based on selected
  // payment method (checkout) - each detail box tells us which
  // payment_method value it belongs to via data-payment-method.
  var radios = document.querySelectorAll('input[name="payment_method"]');
  /**
   * Shows the details of the chosen payment method and hides the others.
   *
   * @returns {void}
   */
  function syncPaymentDetails() {
    var selected = document.querySelector('input[name="payment_method"]:checked');
    document.querySelectorAll('[data-payment-method]').forEach(function (box) {
      box.classList.toggle('d-none', !selected || box.dataset.paymentMethod !== selected.value);
    });
  }
  radios.forEach(function (radio) { radio.addEventListener('change', syncPaymentDetails); });
  if (radios.length) { syncPaymentDetails(); }

  // Checkout: the sums and the possible payment methods depend on the shipping method
  var sumsBox = document.getElementById('checkoutSums');
  if (sumsBox) {
    var all = JSON.parse(sumsBox.dataset.sums);
    var form = document.querySelector('input[name="seen_fee"]').form;

    /**
     * Shows the sums that belong to the chosen shipping and payment method, and only offers the
     * payment methods that go together with the shipping method.
     *
     * @returns {void}
     */
    function updateCheckout() {
      var chosen = form.querySelector('input[name="shipping_method_id"]:checked') || form.querySelector('input[name="shipping_method_id"]');
      var sums = all[chosen ? chosen.value : 0];
      if (!sums) return;
      form.querySelectorAll('input[name="payment_method"]').forEach(function (radio) {
        var possible = sums.methods.indexOf(radio.value) !== -1;
        radio.disabled = !possible;
        radio.closest('label').hidden = !possible;
        radio.closest('label').classList.toggle('d-none', !possible);
        if (!possible) radio.checked = false;
      });
      var payment = form.querySelector('input[name="payment_method"]:checked');
      if (!payment) {
        payment = form.querySelector('input[name="payment_method"]:not(:disabled)');
        if (payment) {
          payment.checked = true;
          payment.dispatchEvent(new Event('change'));
        }
      }
      var texts = sums[payment && payment.value === 'cash_on_delivery' ? 'withFee' : 'plain'];
      var cost = document.getElementById('checkoutShippingCost');
      if (cost) cost.textContent = texts.shipping;
      document.getElementById('checkoutTotal').textContent = texts.total;
      document.querySelectorAll('#checkoutTaxes > div').forEach(function (line, i) {
        line.lastElementChild.textContent = Object.values(texts.taxes)[i];
      });
    }
    form.addEventListener('change', function (event) {
      // Another country: tax and shipping change, so the page is made anew. The server keeps what was
      // entered.
      if (event.target.dataset.country && event.target.value !== event.target.dataset.country) {
        form.noValidate = true;
        form.submit();
        return;
      }
      if (event.target.name === 'shipping_method_id' || event.target.name === 'payment_method') updateCheckout();
    });
    updateCheckout();
  }

  // Filters: leave out what is empty, to keep the address short
  document.querySelectorAll('.product-filter').forEach(function (form) {
    form.addEventListener('submit', function () {
      form.querySelectorAll('input, select').forEach(function (field) { if (field.value === '') field.disabled = true; });
    });
    // Back to this page: the browser may have kept them disabled
    window.addEventListener('pageshow', function () {
      form.querySelectorAll('input, select').forEach(function (field) { field.disabled = false; });
    });
  });

  // Product gallery: clicking a thumbnail moves the Bootstrap carousel to
  // that slide and highlights the active thumbnail (see product/show.php).
  var carousel = document.getElementById('productGallery');
  if (carousel && window.bootstrap) {
    var thumbs = document.querySelectorAll('.gallery-thumb');
    var gallery = bootstrap.Carousel.getOrCreateInstance(carousel, { ride: false });
    thumbs.forEach(function (thumb) {
      thumb.addEventListener('click', function () { gallery.to(Number(thumb.dataset.slideIndex)); });
    });
    carousel.addEventListener('slid.bs.carousel', function (e) {
      thumbs.forEach(function (thumb, i) {
        thumb.classList.toggle('active', i === e.to);
        if (i === e.to) thumb.setAttribute('aria-current', 'true'); else thumb.removeAttribute('aria-current');
      });
    });
  }
});

// A second click on the same button while the answer is still on its way: the
// form is sent once. (The server recognizes it too, see src/Core/FormOnce.php.)
document.addEventListener('submit', function (e) {
  var form = e.target;
  if (e.defaultPrevented || form.method !== 'post' || form.target === '_blank') return;
  if (form.dataset.sent) {
    e.preventDefault();
    return;
  }
  form.dataset.sent = '1';
  setTimeout(function () { delete form.dataset.sent; }, 3000);
});
// "Back" may show the page exactly as it was left: allow sending again
window.addEventListener('pageshow', function () {
  document.querySelectorAll('form[data-sent]').forEach(function (form) { delete form.dataset.sent; });
});
