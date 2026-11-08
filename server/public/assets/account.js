// BlackBox account pages: confirmation for dangerous forms and the 2FA QR code. No inline scripts (strict CSP).
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });

    const qr = document.getElementById('qr');
    if (qr && window.QRCode) {
        new window.QRCode(qr, { text: qr.dataset.uri, width: 200, height: 200, correctLevel: window.QRCode.CorrectLevel.M });
    }
});
