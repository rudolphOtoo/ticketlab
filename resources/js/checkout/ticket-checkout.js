import { breakdown, formatCedis } from './fees.js';

/**
 * Ticket, quantity and zone choice on the public event page, held entirely in the browser.
 *
 * Tapping a tier, a zone or +/- never calls the server: the highlight, seats left and totals update at once.
 * Livewire is only told when the buyer presses Pay, and the server then re-prices and re-validates everything
 * (EventShow::startCheckout), refusing if the total it works out is not the one shown here.
 *
 * The config (built by EventShow::clientCheckout()) is read from a JSON block, not passed in x-data: a Livewire
 * re-render that changed the x-data attribute would rebuild the component and lose the buyer's choices.
 *
 * @param {object} [config] for tests; defaults to the page's [data-checkout-config] block
 */
export default function ticketCheckout(config = readConfig()) {
    return {
        tiers: config.tiers,
        zones: config.zones,
        zoneRequired: config.zoneRequired,
        zoneLabel: config.zoneLabel,
        maxPerOrder: config.maxPerOrder,
        fee: config.fee,
        offer: config.offer ?? null,
        questionnaire: config.questionnaire ?? { sections: [], fields: [] },

        ticketId: config.initial.ticketId,
        quantity: config.initial.quantity,
        zoneId: config.initial.zoneId,

        open: false,
        paying: false,
        registering: false,
        choiceError: '',
        /** Set when the server refused Pay because the page was out of date and sent fresh data. */
        refreshed: false,

        // Wizard state (Alpine-only; never sent to server)
        stepIndex: 0,
        maxReached: 0,
        clientErrors: {},
        completedFree: false,
        stepDirection: 'forward',

        init() {
            this.$watch('ticketId', () => {
                this.clampQuantity();
                this.clearHiddenQuestionAnswers();
                this.syncSteps();
            });
            this.$watch('quantity', () => {
                this.syncSteps();
            });
            this.$watch('zoneId', () => this.clampQuantity());
            this.$nextTick(() => {
                this.clearHiddenQuestionAnswers();
                this.syncSteps();
            });
        },

        get ticket() {
            return this.tiers.find((tier) => tier.id === this.ticketId) ?? null;
        },

        get zone() {
            return this.zones.find((zone) => zone.id === this.zoneId) ?? null;
        },

        tier(id) {
            return this.tiers.find((tier) => tier.id === id) ?? null;
        },

        /** Seats left in this tier for the chosen zone (or overall before a zone is chosen). */
        seatsLeft(tier) {
            if (tier === null) {
                return 0;
            }

            const seats = tier.seats[this.zoneId ?? 0];

            return seats === undefined ? (tier.seats[0] ?? 0) : seats;
        },

        selectable(tier) {
            return tier !== null && tier.onSale && this.seatsLeft(tier) > 0;
        },

        badge(tier) {
            if (tier.status !== null) {
                return tier.status;
            }

            const seats = this.seatsLeft(tier);

            if (seats <= 0) {
                return 'Sold Out';
            }

            return seats <= tier.limitedAt ? 'Limited' : 'Available';
        },

        badgeTone(tier) {
            const badge = this.badge(tier);

            if (badge === 'Limited') {
                return 'limited';
            }

            return badge === 'Available' ? 'available' : 'closed';
        },

        get maxQuantity() {
            return Math.max(1, Math.min(this.maxPerOrder, this.seatsLeft(this.ticket)));
        },

        clampQuantity() {
            this.quantity = Math.max(1, Math.min(this.quantity, this.maxQuantity));
        },

        increment() {
            if (this.quantity < this.maxQuantity) {
                this.quantity++;
            }
        },

        decrement() {
            this.quantity = Math.max(1, this.quantity - 1);
        },

        sectionApplies(sectionId) {
            if (sectionId === null || sectionId === undefined) {
                return true;
            }

            const section = (this.questionnaire.sections ?? []).find((item) => item.id === sectionId);
            if (section === undefined) {
                return true;
            }

            return section.appliesToAll || (this.ticketId !== null && (section.ticketTypeIds ?? []).includes(this.ticketId));
        },

        questionApplies(field) {
            if (field === null || field === undefined) {
                return true;
            }

            if (! this.sectionApplies(field.sectionId ?? null)) {
                return false;
            }

            return field.appliesToAll || (this.ticketId !== null && (field.ticketTypeIds ?? []).includes(this.ticketId));
        },

        isSectionVisible(sectionId) {
            if (! this.sectionApplies(sectionId)) {
                return false;
            }

            return (this.questionnaire.fields ?? []).some((field) => (field.sectionId ?? null) === sectionId && this.questionApplies(field));
        },

        isQuestionVisible(fieldId) {
            const field = (this.questionnaire.fields ?? []).find((item) => item.id === fieldId);

            return this.questionApplies(field ?? null);
        },

        clearHiddenQuestionAnswers() {
            const fields = this.questionnaire.fields ?? [];

            if (fields.length === 0) {
                return;
            }

            this.cachedAnswers = this.cachedAnswers ?? {};

            for (const field of fields) {
                if (this.questionApplies(field)) {
                    continue;
                }

                this.clearWireAnswers(field);
                this.clearDomAnswers(field);

                if (field.scope === 'attendee') {
                    for (let index = 0; index < this.maxPerOrder; index++) {
                        delete this.cachedAnswers[this.fieldErrorKey(field, index)];
                    }

                    continue;
                }

                delete this.cachedAnswers[this.fieldErrorKey(field)];
            }
        },

        clearWireAnswers(field) {
            const responses = this.$wire?.customFieldResponses;
            if (!responses || typeof responses !== 'object') {
                return;
            }

            const next = { ...responses };

            if (field.scope === 'attendee') {
                const groupKey = `${field.key}__per_attendee`;
                const group = next[groupKey];

                if (Array.isArray(group)) {
                    const cleared = [...group];
                    for (let index = 0; index < this.maxPerOrder; index++) {
                        cleared[index] = null;
                    }
                    next[groupKey] = cleared;
                } else if (group && typeof group === 'object') {
                    const cleared = { ...group };
                    for (let index = 0; index < this.maxPerOrder; index++) {
                        cleared[index] = null;
                    }
                    next[groupKey] = cleared;
                }

                for (const key of Object.keys(next)) {
                    if (key.startsWith(`${groupKey}.`)) {
                        delete next[key];
                    }
                }
            } else {
                delete next[field.key];
            }

            this.$wire.customFieldResponses = next;
        },

        clearDomAnswers(field) {
            const roots = [this.$root, typeof document !== 'undefined' ? document : null].filter(Boolean);
            const containers = new Set();
            const indices = field.scope === 'attendee'
                ? Array.from({ length: this.maxPerOrder }, (_, index) => index)
                : [null];

            for (const root of roots) {
                for (const index of indices) {
                    const container = this.findFieldContainer(root, field, index);
                    if (container && ! containers.has(container)) {
                        containers.add(container);
                        clearFieldValueFromDom(container, field);
                    }
                }
            }
        },

        findFieldContainer(root, field, index) {
            const selectors = field.scope === 'attendee'
                ? [
                    `[data-field-key="${cssEscape(field.key)}"][data-attendee-index="${index}"]`,
                    `[data-question-key="${cssEscape(field.key)}"][data-attendee-index="${index}"]`,
                ]
                : [
                    `[data-field-key="${cssEscape(field.key)}"]:not([data-attendee-index])`,
                    `[data-question-key="${cssEscape(field.key)}"]:not([data-attendee-index])`,
                ];

            for (const selector of selectors) {
                const container = root.querySelector?.(selector);
                if (container) {
                    return container;
                }
            }

            return null;
        },

        get totals() {
            const subtotal = this.ticket === null ? 0 : this.ticket.price * this.quantity;
            const discounted = this.applyOfferDiscount(subtotal);

            return {
                subtotal,
                discount: Math.max(0, Math.round(subtotal - discounted)),
                ...breakdown(discounted, this.fee),
            };
        },

        applyOfferDiscount(net) {
            if (this.offer === null || this.ticket === null) {
                return net;
            }

            const ids = this.offer.applicableTicketTypeIds;
            if (Array.isArray(ids) && ids.length > 0 && !ids.includes(this.ticket.id)) {
                return net;
            }

            if (this.offer.minOrderValuePesewas !== null && net < this.offer.minOrderValuePesewas) {
                return net;
            }

            let discount = 0;
            if (this.offer.type === 'percent') {
                discount = net * (this.offer.value / 100);
            } else {
                discount = this.offer.value * 100;
            }

            return Math.max(0, net - discount);
        },

        money(pesewas) {
            return `GHS ${formatCedis(pesewas)}`;
        },

        // ---- Wizard ----

        visibleQuestionnaireFields() {
            return (this.questionnaire.fields ?? []).filter((field) => this.questionApplies(field));
        },

        steps() {
            return visibleSteps(this.questionnaire, this.ticketId);
        },

        currentStep() {
            return this.steps()[this.stepIndex] ?? this.steps()[0] ?? { key: 'contact', title: 'Your details', kind: 'contact' };
        },

        stepCount() {
            return this.steps().length;
        },

        isLastStep() {
            return this.stepIndex >= this.stepCount() - 1;
        },

        progressPct() {
            const count = this.stepCount();
            if (count <= 1) {
                return 100;
            }

            return Math.round(((this.stepIndex + 1) / count) * 100);
        },

        stepIndexFor(kind, sectionId = null) {
            return this.steps().findIndex((step) => {
                if (step.kind !== kind) {
                    return false;
                }

                if (kind !== 'section') {
                    return true;
                }

                return step.sectionId === sectionId;
            });
        },

        goTo(kind, sectionId = null) {
            const index = this.stepIndexFor(kind, sectionId);
            if (index >= 0) {
                this.goToStep(index);
            }
        },

        stepIsComplete(index) {
            return index < this.stepIndex || (index < this.maxReached && index !== this.stepIndex);
        },

        syncSteps() {
            const last = Math.max(0, this.stepCount() - 1);
            if (this.stepIndex > last) {
                this.stepIndex = last;
            }
            if (this.maxReached > last) {
                this.maxReached = last;
            }
            // Drop client errors for fields no longer visible.
            const visibleKeys = new Set(this.visibleQuestionnaireFields().map((f) => f.key));
            for (const key of Object.keys(this.clientErrors)) {
                if (key.startsWith('contact.')) {
                    continue;
                }
                const base = key.split('__per_attendee.')[0];
                if (! visibleKeys.has(base)) {
                    delete this.clientErrors[key];
                }
            }
        },

        reviewItems() {
            const items = [];
            const name = String(this.$wire?.customerName ?? '').trim();
            const email = String(this.$wire?.customerEmail ?? '').trim();
            const phone = String(this.$wire?.customerPhone ?? '').trim();
            items.push({ label: 'Name', value: name || '—' });
            items.push({ label: 'Email', value: email || '—' });
            items.push({ label: 'Phone', value: phone || '—' });

            for (const field of this.visibleQuestionnaireFields().filter((field) => field.scope !== 'attendee')) {
                items.push({
                    label: field.label,
                    value: this.displayFieldValue(field, this.currentValueForField(field)),
                });
            }

            return items;
        },

        firstQuestionStepIndex() {
            const index = this.steps().findIndex((step) => step.kind !== 'contact' && step.kind !== 'review');
            return index >= 0 ? index : 0;
        },

        attendeeReviewCards() {
            const attendeeFields = this.visibleQuestionnaireFields().filter((field) => field.scope === 'attendee');
            const cards = [];

            for (let index = 0; index < this.quantity; index++) {
                const answers = [];
                for (const field of attendeeFields) {
                    answers.push({
                        label: field.label,
                        value: this.displayFieldValue(field, this.currentValueForField(field, index)),
                    });
                }
                cards.push({
                    index,
                    label: this.attendeeLabel(index),
                    answers,
                });
            }

            return cards;
        },

        attendeeLabel(index) {
            const nameField = this.visibleQuestionnaireFields().find((field) => field.scope === 'attendee' && this.isNameLikeField(field));
            if (nameField) {
                const value = this.currentValueForField(nameField, index);
                if (typeof value === 'string' && value.trim() !== '') {
                    return value.trim();
                }
            }

            return `Delegate ${index + 1}`;
        },

        isNameLikeField(field) {
            const key = String(field?.key ?? '').toLowerCase();
            const label = String(field?.label ?? '').toLowerCase();
            return key.includes('name') || label.includes('name') || label.includes('full name');
        },

        displayFieldValue(field, value) {
            if (isBlankAnswer(value)) {
                return '—';
            }

            if (Array.isArray(value)) {
                return value.length > 0 ? value.join(', ') : '—';
            }

            if (typeof value === 'boolean') {
                return value ? 'Yes' : 'No';
            }

            return String(value);
        },

        payLabel() {
            if (this.paying) {
                return 'Processing...';
            }

            if (this.totals.gross <= 0) {
                return 'Complete Registration →';
            }

            return `Pay ${this.money(this.totals.gross)} with Paystack`;
        },

        goBack() {
            if (this.stepIndex > 0) {
                this.stepDirection = 'backward';
                this.stepIndex--;
                this.scrollModalTop();
            }
        },

        goNext() {
            if (! this.validateCurrentStep()) {
                return;
            }

            this.cacheCurrentStepAnswers();
            this.snapshotVisibleAnswers();

            if (! this.isLastStep()) {
                this.stepDirection = 'forward';
                this.stepIndex++;
                this.maxReached = Math.max(this.maxReached, this.stepIndex);
                this.scrollModalTop();
            }
        },

        goToStep(index) {
            const last = Math.max(0, this.stepCount() - 1);
            const next = Math.max(0, Math.min(index, last));
            this.stepDirection = next >= this.stepIndex ? 'forward' : 'backward';
            this.stepIndex = next;
            this.maxReached = Math.max(this.maxReached, this.stepIndex);
            this.scrollModalTop();
        },

        scrollModalTop() {
            this.$nextTick(() => {
                const modal = this.$root?.querySelector?.('[data-checkout-modal-panel]');
                if (modal) {
                    modal.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
                }
            });
        },

        fieldErrorKey(field, index = null) {
            const base = `customFieldResponses.${field.key}`;
            return field.scope === 'attendee' ? `${base}__per_attendee.${index}` : base;
        },

        currentValueForField(field, index = null) {
            // Prefer DOM (works with deferred wire:model and avoids round-trips). Fallback to $wire state.
            const roots = [this.$root, typeof document !== 'undefined' ? document : null].filter(Boolean);
            for (const root of roots) {
                const selector = field.scope === 'attendee'
                    ? `[data-field-key="${cssEscape(field.key)}"][data-attendee-index="${index}"]`
                    : `[data-field-key="${cssEscape(field.key)}"]:not([data-attendee-index])`;
                const container = root.querySelector(selector);
                if (container) {
                    const value = readFieldValueFromDom(container, field);
                    if (! isBlankAnswer(value) || field.type === 'checkbox') {
                        return value;
                    }
                }

                // Fallback for unexpected markup differences.
                const anySelector = field.scope === 'attendee'
                    ? `[data-question-key="${cssEscape(field.key)}"][data-attendee-index="${index}"]`
                    : `[data-question-key="${cssEscape(field.key)}"]:not([data-attendee-index])`;
                const anyContainer = root.querySelector(anySelector);
                if (anyContainer) {
                    const value = readFieldValueFromDom(anyContainer, field);
                    if (! isBlankAnswer(value) || field.type === 'checkbox') {
                        return value;
                    }
                }
            }

            const responses = this.$wire?.customFieldResponses ?? {};
            if (field.scope === 'attendee') {
                const group = responses[`${field.key}__per_attendee`];
                let wireValue = null;
                if (Array.isArray(group)) {
                    wireValue = group[index] ?? null;
                } else if (group && typeof group === 'object') {
                    wireValue = group[index] ?? null;
                }
                if (! isBlankAnswer(wireValue) || typeof wireValue === 'boolean') {
                    return wireValue;
                }

                return this.cachedAnswers?.[this.fieldErrorKey(field, index)] ?? wireValue;
            }

            const wireValue = responses[field.key];
            if (! isBlankAnswer(wireValue) || typeof wireValue === 'boolean') {
                return wireValue;
            }

            return this.cachedAnswers?.[this.fieldErrorKey(field)] ?? wireValue ?? null;
        },

        cacheCurrentStepAnswers() {
            this.cachedAnswers = this.cachedAnswers ?? {};
            const step = this.currentStep();
            if (step.kind === 'contact' || step.kind === 'review') {
                return;
            }

            const fields = this.visibleQuestionnaireFields().filter((field) => (step.kind === 'unsectioned'
                ? (field.sectionId === null || field.sectionId === undefined)
                : field.sectionId === step.sectionId));

            for (const field of fields) {
                if (field.scope === 'attendee') {
                    for (let i = 0; i < this.quantity; i++) {
                        const value = this.currentValueForField(field, i);
                        if (! isBlankAnswer(value) || typeof value === 'boolean') {
                            this.cachedAnswers[this.fieldErrorKey(field, i)] = value;
                        }
                    }
                } else {
                    const value = this.currentValueForField(field);
                    if (! isBlankAnswer(value) || typeof value === 'boolean') {
                        this.cachedAnswers[this.fieldErrorKey(field)] = value;
                    }
                }
            }
        },

        snapshotVisibleAnswers() {
            this.cachedAnswers = this.cachedAnswers ?? {};
            for (const field of this.visibleQuestionnaireFields()) {
                if (field.scope === 'attendee') {
                    for (let i = 0; i < this.quantity; i++) {
                        const value = this.currentValueForField(field, i);
                        if (! isBlankAnswer(value) || typeof value === 'boolean') {
                            this.cachedAnswers[this.fieldErrorKey(field, i)] = value;
                        }
                    }
                    continue;
                }

                const value = this.currentValueForField(field);
                if (! isBlankAnswer(value) || typeof value === 'boolean') {
                    this.cachedAnswers[this.fieldErrorKey(field)] = value;
                }
            }
        },

        validateCurrentStep() {
            this.clientErrors = { ...this.clientErrors };
            const step = this.currentStep();
            const errors = {};

            if (step.kind === 'contact') {
                const name = String(this.$wire?.customerName ?? '').trim();
                const email = String(this.$wire?.customerEmail ?? '').trim();
                const phone = String(this.$wire?.customerPhone ?? '').trim();
                const phoneConfirmation = String(this.$wire?.customerPhoneConfirmation ?? '').trim();
                if (name === '') errors['contact.customerName'] = 'Please enter your full name.';
                if (email === '') errors['contact.customerEmail'] = 'Please enter your email address.';
                else if (! isValidEmail(email)) errors['contact.customerEmail'] = 'Please enter a valid email address.';
                if (phone === '') errors['contact.customerPhone'] = 'Please enter your mobile phone number.';
                else if (! isValidPhone(phone)) errors['contact.customerPhone'] = 'Please enter a valid phone number.';
                const phoneDigits = normalizePhone(phone);
                const confirmationDigits = normalizePhone(phoneConfirmation);
                const phoneMatches = phoneDigits !== '' && confirmationDigits !== ''
                    ? phoneDigits === confirmationDigits
                    : phone === phoneConfirmation;
                if (phoneConfirmation === '' || ! phoneMatches) {
                    errors['contact.customerPhoneConfirmation'] = 'Mobile numbers do not match.';
                }
            } else if (step.kind === 'review') {
                // no field-level validation; final submit revalidates server-side.
            } else {
                const fields = this.visibleQuestionnaireFields().filter((field) => (step.kind === 'unsectioned'
                    ? (field.sectionId === null || field.sectionId === undefined)
                    : field.sectionId === step.sectionId));

                for (const field of fields) {
                    if (field.scope === 'attendee') {
                        for (let i = 0; i < this.quantity; i++) {
                            const key = this.fieldErrorKey(field, i);
                            const message = validateFieldValue(field, this.currentValueForField(field, i), i + 1);
                            if (message) errors[key] = message;
                            else delete this.clientErrors[key];
                        }
                    } else {
                        const key = this.fieldErrorKey(field);
                        const message = validateFieldValue(field, this.currentValueForField(field));
                        if (message) errors[key] = message;
                        else delete this.clientErrors[key];
                    }
                }
            }

            // clear previous errors for this step's scope
            if (step.kind === 'contact') {
                delete this.clientErrors['contact.customerName'];
                delete this.clientErrors['contact.customerEmail'];
                delete this.clientErrors['contact.customerPhone'];
                delete this.clientErrors['contact.customerPhoneConfirmation'];
            }
            this.clientErrors = { ...this.clientErrors, ...errors };

            const keys = Object.keys(errors);
            if (keys.length > 0) {
                this.focusFirstError(keys[0]);
                return false;
            }

            return true;
        },

        focusFirstError(key) {
            this.$nextTick(() => {
                const root = this.$root;
                if (! root) return;
                let el = null;
                if (key === 'contact.customerName') el = root.querySelector('#customerName');
                else if (key === 'contact.customerEmail') el = root.querySelector('#customerEmail');
                else if (key === 'contact.customerPhone') el = root.querySelector('#customerPhone');
                else if (key === 'contact.customerPhoneConfirmation') el = root.querySelector('#customerPhoneConfirmation');
                else {
                    // key is like customFieldResponses.foo or ...foo__per_attendee.0
                    const match = key.match(/^customFieldResponses\.(.+?)(?:__per_attendee\.(\d+))?$/);
                    if (match) {
                        const fieldKey = match[1];
                        const idx = match[2];
                        const selector = idx !== undefined
                            ? `[data-field-key="${cssEscape(fieldKey)}"][data-attendee-index="${idx}"]`
                            : `[data-field-key="${cssEscape(fieldKey)}"]:not([data-attendee-index])`;
                        el = root.querySelector(selector);
                    }
                }
                if (el) {
                    const focusable = el.matches('input,select,textarea') ? el : el.querySelector('input,select,textarea,button,[tabindex]:not([tabindex="-1"])');
                    (focusable ?? el).focus?.({ preventScroll: false });
                    (focusable ?? el).scrollIntoView?.({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
                }
            });
        },

        stepForFieldKey(fieldKey, attendeeIndex = null) {
            const field = (this.questionnaire.fields ?? []).find((item) => item.key === fieldKey);
            if (! field) return 0;
            const steps = this.steps();
            if (field.sectionId === null || field.sectionId === undefined) {
                const idx = steps.findIndex((s) => s.kind === 'unsectioned');
                return idx >= 0 ? idx : 0;
            }
            const idx = steps.findIndex((s) => s.kind === 'section' && s.sectionId === field.sectionId);
            return idx >= 0 ? idx : 0;
        },

        jumpToFirstServerError() {
            this.$nextTick(() => {
                const root = this.$root;
                if (! root) return;

                // Order-level errors stay visible at top (no step jump needed) but ensure modal is open.
                const contactError = root.querySelector('[data-error-step="contact"]');
                if (contactError) {
                    this.goToStep(0);
                    this.focusElement(contactError);
                    return;
                }

                const questionError = root.querySelector('[data-error-step="question"]');
                if (questionError) {
                    const fieldKey = questionError.getAttribute('data-question-key');
                    const attendee = questionError.getAttribute('data-attendee-index');
                    const stepIndex = fieldKey ? this.stepForFieldKey(fieldKey, attendee) : 0;
                    this.goToStep(stepIndex);
                    this.$nextTick(() => this.focusElement(questionError));
                }
            });
        },

        focusElement(container) {
            const focusable = container.matches('input,select,textarea') ? container : container.querySelector('input,select,textarea,button,[tabindex]:not([tabindex="-1"])');
            (focusable ?? container).scrollIntoView?.({ behavior: prefersReducedMotion() ? 'auto' : 'smooth', block: 'center' });
            (focusable ?? container).focus?.({ preventScroll: true });
        },

        handleEnter(event) {
            if (event.key !== 'Enter') return;
            const target = event.target;
            if (! target || target.tagName === 'TEXTAREA' || target.isContentEditable) return;
            if (target.tagName === 'BUTTON' || target.type === 'submit') return;
            event.preventDefault();
            if (this.isLastStep()) {
                this.submit();
            } else {
                this.goNext();
            }
        },

        /** Opens the details form; the choices are checked here only so the buyer hears about them straight away. */
        proceed() {
            this.choiceError = '';

            if (!this.selectable(this.ticket)) {
                this.choiceError = 'Select a ticket tier that is on sale before continuing.';
            } else if (this.zoneRequired && this.zone === null) {
                this.choiceError = `Choose your ${this.zoneLabel} to continue.`;
            }

            if (this.choiceError !== '') {
                this.$nextTick(() => document.getElementById('tickets')?.scrollIntoView({ behavior: prefersReducedMotion() ? 'auto' : 'smooth' }));

                return;
            }

            this.open = true;
            this.stepIndex = 0;
            this.maxReached = 0;
            this.clientErrors = {};
            this.completedFree = false;
            this.syncSteps();
        },

        /**
         * Fresh prices, seats and fee settings from the server after it refused Pay (EventShow::pricesOrSeatsChanged).
         * The buyer's tier, zone and quantity stay as they were, trimmed to what is now available.
         */
        refresh(config) {
            this.tiers = config.tiers;
            this.zones = config.zones;
            this.fee = config.fee;
            this.offer = config.offer ?? null;
            this.maxPerOrder = config.maxPerOrder;
            this.questionnaire = config.questionnaire ?? this.questionnaire;
            this.clampQuantity();
            this.clearHiddenQuestionAnswers();
            this.syncSteps();
            this.refreshed = true;
            this.jumpToFirstServerError();
        },

        async submit() {
            if (! this.isLastStep()) {
                this.goNext();
                return;
            }

            await this.pay();
        },

        /** The only moment the selection reaches Livewire: deferred properties travel with the startCheckout call. */
        async pay() {
            if (this.paying || this.registering) {
                return;
            }

            this.choiceError = '';

            if (!this.selectable(this.ticket)) {
                this.choiceError = 'This ticket is no longer available for your choice. Close this form and pick another.';

                return;
            }

            if (this.currentStep().kind !== 'review' && ! this.validateCurrentStep()) {
                return;
            }

            this.paying = true;
            this.refreshed = false;
            this.completedFree = false;
            this.$wire.ticketTypeId = this.ticketId;
            this.$wire.quantity = this.quantity;
            this.$wire.subdivisionId = this.zoneId;
            this.$wire.clientTotalPesewas = this.totals.gross;

            try {
                await this.$wire.startCheckout();
                if (this.totals.gross === 0 && ! this.hasServerOrderErrors()) {
                    this.completedFree = true;
                }
                this.jumpToFirstServerError();
            } finally {
                this.paying = false;
            }
        },

        async registerWithoutPaying() {
            if (this.paying || this.registering) {
                return;
            }

            this.choiceError = '';

            if (!this.selectable(this.ticket)) {
                this.choiceError = 'This ticket is no longer available for your choice. Close this form and pick another.';

                return;
            }

            if (this.totals.gross <= 0) {
                this.choiceError = 'This registration is free. Use the normal registration button.';

                return;
            }

            if (! this.validateCurrentStep()) {
                return;
            }

            this.registering = true;
            this.refreshed = false;
            this.$wire.ticketTypeId = this.ticketId;
            this.$wire.quantity = this.quantity;
            this.$wire.subdivisionId = this.zoneId;
            this.$wire.clientTotalPesewas = this.totals.gross;

            try {
                await this.$wire.registerWithoutPaying();
                this.jumpToFirstServerError();
            } finally {
                this.registering = false;
            }
        },

        async registerPayLater() {
            return this.registerWithoutPaying();
        },

        hasServerOrderErrors() {
            const root = this.$root;
            if (! root) return false;
            return root.querySelector('[data-order-error], [data-server-error]') !== null;
        },

        clientErrorForContact(field) {
            return this.clientErrors[`contact.${field}`] ?? null;
        },

        clientErrorForField(field, index = null) {
            return this.clientErrors[this.fieldErrorKey(field, index)] ?? null;
        },

        cachedAnswers: {},
    };
}

export function visibleSteps(questionnaire, ticketId) {
    const sections = questionnaire?.sections ?? [];
    const fields = questionnaire?.fields ?? [];
    const steps = [{ key: 'contact', title: 'Your details', kind: 'contact', label: 'Details' }];

    const applies = (field) => {
        const section = sections.find((s) => s.id === (field.sectionId ?? null));
        const sectionOk = ! section || section.appliesToAll || (ticketId !== null && (section.ticketTypeIds ?? []).includes(ticketId));
        if (! sectionOk) return false;
        return field.appliesToAll || (ticketId !== null && (field.ticketTypeIds ?? []).includes(ticketId));
    };

    const visible = fields.filter(applies);
    const hasUnsectioned = visible.some((f) => f.sectionId === null || f.sectionId === undefined);
    if (hasUnsectioned) {
        steps.push({ key: 'unsectioned', title: 'Additional information', kind: 'unsectioned', sectionId: null, label: 'Questions' });
    }

    for (const section of sections) {
        const hasFields = visible.some((f) => f.sectionId === section.id);
        if (hasFields) {
            const title = section.title || 'Questions';
            steps.push({ key: `section-${section.id}`, title, kind: 'section', sectionId: section.id, label: title });
        }
    }

    steps.push({ key: 'review', title: 'Review & confirm', kind: 'review', label: 'Review' });

    return steps;
}

export function shouldUseChoiceCards(type, options) {
    const count = Array.isArray(options) ? options.length : 0;
    return ['radio', 'select'].includes(type) && count >= 2 && count <= 4;
}

export function isBlankAnswer(value) {
    if (value === null || value === undefined) return true;
    if (typeof value === 'string') return value.trim() === '';
    if (Array.isArray(value)) return value.length === 0;
    if (typeof value === 'boolean') return false;
    return false;
}

export function isValidEmail(value) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
}

export function isValidPhone(value) {
    return /^[0-9+()\-\s]{7,50}$/.test(String(value).trim());
}

export function normalizePhone(value) {
    let digits = String(value ?? '').replace(/\D+/g, '');
    if (digits.startsWith('00')) digits = digits.slice(2);
    if (digits.startsWith('0') && digits.length === 10) digits = `233${digits.slice(1)}`;
    if (digits.length === 9 && /^[235][0-9]{8}$/.test(digits)) digits = `233${digits}`;
    return /^[1-9][0-9]{7,14}$/.test(digits) ? digits : '';
}

export function validateFieldValue(field, value, attendeeNumber = null) {
    const label = attendeeNumber ? `${field.label} (Attendee ${attendeeNumber})` : field.label;
    const options = Array.isArray(field.options) ? field.options : [];
    const hasChoices = options.length > 0 && ['select', 'radio', 'checkbox'].includes(field.type);
    const isMulti = field.type === 'checkbox' && hasChoices;
    const isBool = field.type === 'checkbox' && ! hasChoices;
    const required = !! field.required;

    if (! required) {
        if (isBlankAnswer(value)) return null;
    } else {
        if (isBool) {
            return value === true ? null : `Please confirm ${label}.`;
        }
        if (isBlankAnswer(value)) {
            return `Please provide ${label}.`;
        }
    }

    if (isBlankAnswer(value)) return null;

    if (isMulti) {
        const selected = Array.isArray(value) ? value : [value];
        const allowed = new Set(options);
        if (selected.some((item) => ! allowed.has(item))) return `Please select valid options for ${label}.`;
        return null;
    }

    if (hasChoices) {
        if (! options.includes(value)) return `Please select a valid option for ${label}.`;
        return null;
    }

    if (field.type === 'email' && ! isValidEmail(value)) return `Please enter a valid email for ${label}.`;
    if (field.type === 'phone' && ! isValidPhone(value)) return `Please enter a valid phone number for ${label}.`;
    if (field.type === 'number' && Number.isNaN(Number(value))) return `Please enter a valid number for ${label}.`;
    if (field.type === 'date') {
        const t = Date.parse(String(value));
        if (Number.isNaN(t)) return `Please enter a valid date for ${label}.`;
    }

    return null;
}

export function readFieldValueFromDom(container, field) {
    const options = Array.isArray(field.options) ? field.options : [];
    const hasChoices = options.length > 0 && ['select', 'radio', 'checkbox'].includes(field.type);
    const isMulti = field.type === 'checkbox' && hasChoices;
    const isBool = field.type === 'checkbox' && ! hasChoices;

    if (isMulti) {
        return Array.from(container.querySelectorAll('input[type="checkbox"]:checked')).map((el) => el.value);
    }
    if (isBool) {
        const input = container.querySelector('input[type="checkbox"]');
        return input ? !!input.checked : null;
    }
    if (field.type === 'radio' || (field.type === 'select' && hasChoices && options.length <= 4)) {
        const checked = container.querySelector('input[type="radio"]:checked');
        return checked ? checked.value : '';
    }
    const input = container.querySelector('select, textarea, input');
    if (! input) return null;
    return input.value;
}

export function clearFieldValueFromDom(container, field) {
    const options = Array.isArray(field.options) ? field.options : [];
    const hasChoices = options.length > 0 && ['select', 'radio', 'checkbox'].includes(field.type);
    const isMulti = field.type === 'checkbox' && hasChoices;
    const isBool = field.type === 'checkbox' && !hasChoices;
    const dispatch = (element, name) => {
        if (typeof Event === 'undefined') {
            element.dispatchEvent?.({ type: name, bubbles: true });
            return;
        }
        element.dispatchEvent?.(new Event(name, { bubbles: true }));
    };

    if (isMulti || isBool) {
        for (const input of container.querySelectorAll('input[type="checkbox"]')) {
            input.checked = false;
            dispatch(input, 'change');
        }
        return;
    }

    if (field.type === 'radio' || (field.type === 'select' && hasChoices && options.length <= 4)) {
        for (const input of container.querySelectorAll('input[type="radio"]')) {
            input.checked = false;
            dispatch(input, 'change');
        }
        return;
    }

    const input = container.querySelector('select, textarea, input');
    if (!input) {
        return;
    }

    input.value = '';
    dispatch(input, 'input');
    dispatch(input, 'change');
}

export function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function cssEscape(value) {
    if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
        return CSS.escape(String(value));
    }
    return String(value).replace(/[^a-zA-Z0-9_\-]/g, (m) => `\\${m}`);
}

function readConfig() {
    const block = document.querySelector('[data-checkout-config]');

    return JSON.parse(block?.textContent ?? '{}');
}
