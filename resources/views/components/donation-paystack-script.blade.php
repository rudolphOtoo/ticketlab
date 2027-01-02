<script>
    window.loadPaystack ??= () => (window.__paystackLoading ??= new Promise((resolve, reject) => {
        if (typeof PaystackPop !== 'undefined') {
            resolve();

            return;
        }

        const script = document.createElement('script');
        script.src = 'https://js.paystack.co/v2/inline.js';
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => {
            window.__paystackLoading = null;
            reject(new Error('Paystack could not be loaded.'));
        };
        document.head.appendChild(script);
    }));

    (() => {
        const preload = () => (window.requestIdleCallback ?? setTimeout)(() => window.loadPaystack().catch(() => {}));

        document.readyState === 'complete' ? preload() : window.addEventListener('load', preload, { once: true });
    })();

    if (!window.__donationPaystackListenerRegistered) {
        window.__donationPaystackListenerRegistered = true;

        document.addEventListener('livewire:init', () => {
            // The transaction (amount, neutral payout subaccount) is opened on the server; the popup only resumes it.
            Livewire.on('open-donation-paystack', (event) => {
                const accessCode = event?.accessCode ?? event?.detail?.accessCode;

                if (! accessCode) {
                    return;
                }

                window.loadPaystack()
                    .then(() => new PaystackPop().resumeTransaction(accessCode, {
                        onSuccess: (transaction) => {
                            Livewire.dispatch('donation-payment-completed', { reference: transaction.reference });
                            Livewire.dispatch('donation-completed');
                        },
                        onCancel: () => Livewire.dispatch('donation-payment-cancelled'),
                        onError: () => Livewire.dispatch('donation-payment-cancelled'),
                    }))
                    .catch(() => Livewire.dispatch('donation-payment-cancelled'));
            });
        });
    }
</script>
