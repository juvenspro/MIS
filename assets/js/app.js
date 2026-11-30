document.addEventListener('DOMContentLoaded', () => {
    const side = document.querySelector('.sidebar');

    document.querySelectorAll('[data-menu-toggle]').forEach((button) => {
        button.addEventListener('click', () => side?.classList.toggle('open'));
    });

    document.addEventListener('click', (event) => {
        if (
            window.innerWidth <= 900 &&
            side?.classList.contains('open') &&
            !side.contains(event.target) &&
            !event.target.closest('[data-menu-toggle]')
        ) {
            side.classList.remove('open');
        }
    });

    document.querySelectorAll('[data-confirm]').forEach((element) => {
        element.addEventListener('click', (event) => {
            if (!confirm(element.dataset.confirm || 'Are you sure?')) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const input = document.querySelector(button.dataset.passwordToggle);
            if (input) {
                input.type = input.type === 'password' ? 'text' : 'password';
            }
        });
    });

    /* ---------------------------------------------------------
       STUDENT CLASS / A-LEVEL COMBINATION
       ---------------------------------------------------------
       The PHP pages now mark S4, S5 and S6 with:
       data-requires-combination="1"

       This means the UI no longer depends only on the exact
       education-level code being "ALEVEL".
    ---------------------------------------------------------- */
    document.querySelectorAll('[data-class-select]').forEach((classSelect) => {
        const form = classSelect.closest('form');
        const comboWrap = form?.querySelector('[data-combination-wrap]');
        const comboSelect = comboWrap?.querySelector('[data-combination-select], select[name="combination_id"]');

        const syncCombination = () => {
            if (!comboWrap || !comboSelect) {
                return;
            }

            const selectedClass = classSelect.options[classSelect.selectedIndex];
            const classId = String(classSelect.value || '');
            const requiresCombination = selectedClass?.dataset.requiresCombination === '1';

            comboWrap.classList.toggle('hidden', !requiresCombination);
            comboSelect.required = requiresCombination;
            comboSelect.disabled = !requiresCombination;

            if (!requiresCombination) {
                comboSelect.value = '';
                return;
            }

            const combinationOptions = Array.from(comboSelect.options).slice(1);

            // If combinations were explicitly assigned to this class in
            // Academic Structure, show only those assigned combinations.
            // If no class-combination assignments exist yet, show all active
            // combinations so S4/S5/S6 registration can still proceed.
            const classHasAssignments = combinationOptions.some((option) => {
                const allowedClasses = (option.dataset.classes || '')
                    .split(',')
                    .map((value) => value.trim())
                    .filter(Boolean);

                return allowedClasses.includes(classId);
            });

            combinationOptions.forEach((option) => {
                const allowedClasses = (option.dataset.classes || '')
                    .split(',')
                    .map((value) => value.trim())
                    .filter(Boolean);

                const allowed = !classHasAssignments || allowedClasses.includes(classId);
                option.hidden = !allowed;
                option.disabled = !allowed;
            });

            if (comboSelect.selectedOptions[0]?.disabled) {
                comboSelect.value = '';
            }
        };

        classSelect.addEventListener('change', syncCombination);
        syncCombination();
    });

    /* Partial-payment fields */
    const amount = document.querySelector('[data-pay-amount]');
    const balance = document.querySelector('[data-balance]');
    const partial = document.querySelector('[data-partial-fields]');

    const syncPartial = () => {
        if (!amount || !balance || !partial) {
            return;
        }

        const enteredAmount = parseFloat(amount.value || '0');
        const currentBalance = parseFloat(balance.value || '0');
        const show = enteredAmount > 0 && enteredAmount < currentBalance;

        partial.classList.toggle('hidden', !show);
        partial.querySelectorAll('[data-partial-required]').forEach((field) => {
            field.required = show;
        });
    };

    amount?.addEventListener('input', syncPartial);
    syncPartial();

    setTimeout(() => {
        document.querySelectorAll('.alert.auto-hide').forEach((alert) => alert.remove());
    }, 5000);
});
