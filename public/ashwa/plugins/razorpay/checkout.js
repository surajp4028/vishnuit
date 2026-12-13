window.AshwaGateway = function (job) {
  var gateway = job.gateway || {};
  function fail(msg) {
    if (typeof job.fail === 'function') job.fail(msg);
  }
  function load() {
    return new Promise(function (resolve) {
      if (window.Razorpay) return resolve(true);
      var s = document.createElement('script');
      s.src = 'https://checkout.razorpay.com/v1/checkout.js';
      s.onload = function () { resolve(true); };
      s.onerror = function () { resolve(false); };
      document.body.appendChild(s);
    });
  }
  load().then(function (ok) {
    if (!ok || !window.Razorpay) {
      fail('Could not open the payment window. Your order is saved — the store will contact you.');
      return;
    }
    var form = job.form;
    var rp = new window.Razorpay({
      key: gateway.keyId,
      order_id: gateway.orderId,
      amount: gateway.amount,
      currency: gateway.currency || 'INR',
      name: job.storeName || '',
      description: 'Order #' + (job.orderNo || ''),
      prefill: {
        name: form && form.querySelector('[name=name]') ? form.querySelector('[name=name]').value : '',
        email: form && form.querySelector('[name=email]') ? form.querySelector('[name=email]').value : '',
        contact: form && form.querySelector('[name=phone]') ? form.querySelector('[name=phone]').value : ''
      },
      theme: { color: '#0a0f1f' },
      handler: function (res) {
        var base = (window.ASHWA_BASE || '').replace(/\/$/, '');
        fetch(base + '/api/verify', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          credentials: 'same-origin',
          body: JSON.stringify(res)
        }).then(function (vr) { return vr.json().catch(function () { return {}; }); })
          .catch(function () { return {}; })
          .then(function (verified) {
            if (typeof job.showDone === 'function') {
              job.showDone(job.orderNo, job.total, job.method, {
                downloads: verified.downloads || [],
                downloadsPending: !!verified.downloadsPending
              });
            }
          });
      },
      modal: {
        ondismiss: function () {
          var base = (window.ASHWA_BASE || '').replace(/\/$/, '');
          fetch(base + '/api/verify', {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ razorpay_order_id: gateway.orderId })
          }).catch(function () {});
          fail("Payment was not completed, so the order wasn't placed. You can try again or choose another payment method.");
        }
      }
    });
    rp.open();
  });
};
