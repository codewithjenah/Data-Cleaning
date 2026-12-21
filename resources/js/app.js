const sidebar = document.getElementById('workspace-sidebar');
const sidebarToggle = document.getElementById('sidebar-toggle');

if (sidebar && sidebarToggle) {
    const preference = 'workspace.sidebarCollapsed';
    const setCollapsed = (collapsed) => {
        sidebar.toggleAttribute('data-collapsed', collapsed);
        sidebar.querySelectorAll('.sidebar-link').forEach((link) => {
            if (collapsed) {
                link.title = link.textContent.trim().replace(/\s+/g, ' ');
            } else {
                link.removeAttribute('title');
            }
        });
        sidebarToggle.setAttribute('aria-expanded', String(!collapsed));
        sidebarToggle.title = collapsed ? 'Expand sidebar' : 'Collapse sidebar';
        sidebarToggle.setAttribute('aria-label', sidebarToggle.title);
    };

    try {
        setCollapsed(localStorage.getItem(preference) === 'true');
    } catch {
        // Keep the default layout when browser storage is blocked.
    }

    sidebarToggle.addEventListener('click', () => {
        const collapsed = sidebarToggle.getAttribute('aria-expanded') === 'true';
        setCollapsed(collapsed);
        try {
            localStorage.setItem(preference, String(collapsed));
        } catch {
            // The toggle still works for this page.
        }
    });
}

const accountMenus = [...document.querySelectorAll('[data-account-menu]')];

let confirmedForm = null;

const submitConfirmedForm = (form, submitter) => {
    confirmedForm = form;

    try {
        form.requestSubmit(submitter ?? undefined);
    } finally {
        confirmedForm = null;
    }
};

const confirmationDialog = document.querySelector('[data-confirmation-dialog]');

if (confirmationDialog instanceof HTMLDialogElement && typeof confirmationDialog.showModal === 'function') {
    const title = confirmationDialog.querySelector('#confirmation-title');
    const message = confirmationDialog.querySelector('#confirmation-message');
    const icon = confirmationDialog.querySelector('[data-confirmation-icon]');
    const action = confirmationDialog.querySelector('[data-confirmation-action]');
    let pendingConfirmation = null;

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm-title') || form === confirmedForm) {
            return;
        }

        event.preventDefault();
        if (pendingConfirmation !== null) {
            return;
        }

        pendingConfirmation = { form, submitter: event.submitter };
        const danger = form.hasAttribute('data-confirm-danger');
        title.textContent = form.dataset.confirmTitle;
        message.textContent = form.dataset.confirmMessage;
        action.textContent = form.dataset.confirmAction;
        icon.toggleAttribute('data-danger', danger);
        action.toggleAttribute('data-danger', danger);
        confirmationDialog.returnValue = '';
        confirmationDialog.showModal();
    });

    confirmationDialog.addEventListener('close', () => {
        const confirmation = pendingConfirmation;
        pendingConfirmation = null;

        if (confirmation && confirmationDialog.returnValue === 'confirm') {
            submitConfirmedForm(confirmation.form, confirmation.submitter);
        }
    });

    document.querySelectorAll('form[data-confirm-title]').forEach((form) => {
        form.removeAttribute('inert');
    });
}

const reviewSaveToast = document.querySelector('[data-review-save-toast]');

if (reviewSaveToast instanceof HTMLElement) {
    const dismissReviewSaveToast = () => reviewSaveToast.remove();
    const dismissButton = reviewSaveToast.querySelector('[data-dismiss-review-save-toast]');

    if (dismissButton instanceof HTMLButtonElement) {
        dismissButton.addEventListener('click', dismissReviewSaveToast);
    }

    window.setTimeout(dismissReviewSaveToast, 8000);
}

if (accountMenus.length > 0) {
    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Node)) {
            return;
        }

        accountMenus.forEach((menu) => {
            if (menu.open && !menu.contains(event.target)) {
                menu.open = false;
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || confirmationDialog?.open) {
            return;
        }

        const openMenu = accountMenus.find((menu) => menu.open);

        if (!(openMenu instanceof HTMLDetailsElement)) {
            return;
        }

        openMenu.open = false;
        openMenu.querySelector('summary')?.focus();
    });
}

document.querySelectorAll('[data-avatar-upload-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const avatarInput = form.querySelector('[data-avatar-upload]');

    if (!(avatarInput instanceof HTMLInputElement)) {
        return;
    }

    avatarInput.addEventListener('change', () => {
        if (!avatarInput.files?.length) {
            return;
        }

        const uploadStatus = form.querySelector('[data-avatar-upload-status]');

        if (uploadStatus instanceof HTMLElement) {
            uploadStatus.textContent = 'Uploading profile image.';
        }

        form.requestSubmit();
    });
});

const workbookInput = document.querySelector('#workbook');
const workbookFileName = document.querySelector('#workbook-file-name');
const uploadButton = document.querySelector('#upload-submit');

if (workbookInput instanceof HTMLInputElement && workbookFileName instanceof HTMLElement) {
    workbookInput.addEventListener('change', () => {
        const selectedFile = workbookInput.files?.[0];
        workbookFileName.textContent = selectedFile?.name ?? 'No file selected';

        if (uploadButton instanceof HTMLButtonElement) {
            uploadButton.disabled = !selectedFile;
        }
    });
}

const workbookDropzone = document.querySelector('#workbook-dropzone');

if (workbookDropzone instanceof HTMLElement && workbookInput instanceof HTMLInputElement) {
    workbookDropzone.addEventListener('dragover', (event) => {
        event.preventDefault();
        workbookDropzone.classList.add('border-royal-700', 'bg-blue-50');
    });

    workbookDropzone.addEventListener('dragleave', (event) => {
        if (event.target === workbookDropzone) {
            workbookDropzone.classList.remove('border-royal-700', 'bg-blue-50');
        }
    });

    workbookDropzone.addEventListener('drop', (event) => {
        event.preventDefault();
        workbookDropzone.classList.remove('border-royal-700', 'bg-blue-50');

        if (event instanceof DragEvent && event.dataTransfer?.files.length) {
            workbookInput.files = event.dataTransfer.files;
            workbookInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

const workbookForm = document.querySelector('#workbook-upload-form');
const uploadStatus = document.querySelector('#upload-status');

if (
    workbookForm instanceof HTMLFormElement
    && uploadButton instanceof HTMLButtonElement
    && uploadStatus instanceof HTMLElement
) {
    workbookForm.addEventListener('submit', () => {
        uploadButton.disabled = true;
        uploadButton.textContent = 'Checking workbook...';
        uploadStatus.classList.remove('hidden');
    });
}

document.querySelectorAll('[data-password-toggle]').forEach((toggleButton) => {
    if (!(toggleButton instanceof HTMLButtonElement)) {
        return;
    }

    const passwordInputId = toggleButton.getAttribute('aria-controls');
    const passwordInput = passwordInputId ? document.getElementById(passwordInputId) : null;

    if (!(passwordInput instanceof HTMLInputElement)) {
        return;
    }

    const passwordSlash = toggleButton.querySelector('[data-password-slash]');

    if (!(passwordSlash instanceof SVGElement)) {
        return;
    }

    toggleButton.addEventListener('click', () => {
        const isHidden = passwordInput.type === 'password';
        const actionLabel = isHidden ? 'Hide password' : 'Show password';

        passwordInput.type = isHidden ? 'text' : 'password';
        toggleButton.setAttribute('aria-label', actionLabel);
        toggleButton.setAttribute('aria-pressed', String(isHidden));
        toggleButton.title = actionLabel;
        passwordSlash.classList.toggle('hidden', !isHidden);
    });
});

document.querySelectorAll('[data-auth-submit-form]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    form.addEventListener('submit', () => {
        const submitButton = form.querySelector('[data-auth-submit-button]');
        const submitLabel = submitButton?.querySelector('[data-auth-submit-label]');
        const loadingIndicator = submitButton?.querySelector('[data-auth-submit-indicator]');

        if (!(submitButton instanceof HTMLButtonElement) || !(submitLabel instanceof HTMLElement) || !(loadingIndicator instanceof HTMLElement)) {
            return;
        }

        submitButton.disabled = true;
        submitButton.setAttribute('aria-busy', 'true');
        submitLabel.textContent = submitButton.dataset.loadingLabel ?? 'Please wait...';
        loadingIndicator.classList.remove('hidden');
    });
});

const workbookReviewForm = document.querySelector('[data-workbook-review-form]');

if (workbookReviewForm instanceof HTMLFormElement) {
    const validationControls = [...workbookReviewForm.querySelectorAll('[data-validation-field]')];
    const fieldStyles = {
        invalid: {
            input: ['border-red-400', 'bg-red-50', 'focus:border-red-600', 'focus:ring-red-100'],
            feedback: ['text-red-700', 'bg-red-100'],
            icon: '!',
        },
        valid: {
            input: ['border-green-300', 'bg-green-50/50', 'focus:border-green-600', 'focus:ring-green-100'],
            feedback: ['text-green-700', 'bg-green-100'],
            icon: '✓',
        },
        pending: {
            input: ['border-amber-300', 'bg-amber-50', 'focus:border-amber-600', 'focus:ring-amber-100'],
            feedback: ['text-amber-800', 'bg-amber-100'],
            icon: '…',
        },
        empty: {
            input: ['border-slate-300', 'bg-white', 'focus:border-teal-600', 'focus:ring-teal-100'],
            feedback: ['text-slate-500', 'bg-slate-100'],
            icon: '',
        },
    };

    const uniqueFields = new Set(['student_id', 'lrn']);
    const baseInputStyles = Object.values(fieldStyles).flatMap((styles) => styles.input);
    const feedbackTextStyles = Object.values(fieldStyles).map((styles) => styles.feedback[0]);
    const feedbackIconStyles = Object.values(fieldStyles).map((styles) => styles.feedback[1]);
    const normalizeUnpaddedBirthdate = (value) => {
        const match = /^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/.exec(value.trim());

        if (!match) {
            return value;
        }

        const year = Number(match[1]);
        const month = Number(match[2]);
        const day = Number(match[3]);
        const isLeapYear = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
        const daysInMonth = [31, isLeapYear ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        if (year < 1 || month < 1 || month > 12 || day < 1 || day > daysInMonth[month - 1]) {
            return value;
        }

        return `${match[1]}-${match[2].padStart(2, '0')}-${match[3].padStart(2, '0')}`;
    };

    const normalizeYearLevel = (value) => {
        const match = /^(?:year\s*)?([1-6])(?:st|nd|rd|th)?(?:\s*(?:year|yr)\.?)?$/i.exec(value.trim());

        return match ? match[1] : value;
    };

    workbookReviewForm.querySelectorAll('[data-validation-field="year_level"]').forEach((control) => {
        control.addEventListener('input', () => {
            const standardizedYearLevel = normalizeYearLevel(control.value);

            if (standardizedYearLevel !== control.value) {
                control.value = standardizedYearLevel;
            }
        });
    });

    workbookReviewForm.querySelectorAll('[data-birthdate-picker]').forEach((picker) => {
        const birthdateField = picker.closest('[data-review-field]')?.querySelector('[data-validation-field="birthdate"]');

        if (!(picker instanceof HTMLInputElement) || !(birthdateField instanceof HTMLInputElement)) {
            return;
        }

        picker.addEventListener('change', () => {
            birthdateField.value = picker.value;
            birthdateField.dispatchEvent(new Event('input', { bubbles: true }));
        });

        birthdateField.addEventListener('input', () => {
            const normalizedBirthdate = normalizeUnpaddedBirthdate(birthdateField.value);

            if (normalizedBirthdate !== birthdateField.value) {
                birthdateField.value = normalizedBirthdate;
            }

            picker.value = normalizedBirthdate;
        });
    });

    const getDuplicateCount = (field, value) => validationControls.filter((control) => (
        control.dataset.validationField === field
        && control.value.trim() === value
    )).length;

    const getFieldResult = (control) => {
        const field = control.dataset.validationField;
        const value = control.value.trim();
        const serverIssues = (control.dataset.serverIssues ?? '').split(',').filter(Boolean);
        const hadServerDuplicate = serverIssues.includes('duplicate');
        let result = { state: 'valid', message: 'Value passes validation.', requiresServerCheck: false };

        if (field === 'student_id') {
            result = value === ''
                ? { state: 'invalid', message: 'Student ID No. is required.' }
                : { state: 'valid', message: 'Student ID is present.' };
        } else if (field === 'lrn') {
            if (value === '') {
                result = { state: 'invalid', message: 'LRN is required; use 0 only when unavailable.' };
            } else if (value === '0') {
                result = { state: 'valid', message: 'Unavailable LRN placeholder; this is not an actual LRN.' };
            } else if (!/^\d{12}$/.test(value)) {
                result = { state: 'invalid', message: 'Enter exactly 12 digits, or 0 if the LRN is unavailable.' };
            } else {
                result = { state: 'valid', message: 'LRN format is valid.' };
            }
        } else if (field === 'philsys_id' || field === 'fourps_id') {
            if (value === '') {
                result = { state: 'empty', message: '' };
            } else if (!/^[\d\s-]+$/.test(value) || value.replace(/[\s-]/g, '').length !== 16) {
                result = { state: 'invalid', message: 'Enter all 16 digits; the system will standardize the hyphens when saved.' };
            } else {
                result = { state: 'valid', message: 'All 16 digits are present; hyphens will be standardized when saved.' };
            }
        } else if (field === 'sex') {
            result = ['MALE', 'FEMALE'].includes(value)
                ? { state: 'valid', message: 'Sex value is valid.' }
                : { state: 'invalid', message: 'Choose MALE or FEMALE after verifying the source.' };
        } else if (field === 'birthdate') {
            const normalizedBirthdate = normalizeUnpaddedBirthdate(value);
            const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(normalizedBirthdate);
            const year = match ? Number(match[1]) : 0;
            const month = match ? Number(match[2]) : 0;
            const day = match ? Number(match[3]) : 0;
            const isLeapYear = year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
            const daysInMonth = [31, isLeapYear ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

            result = match && year > 0 && month >= 1 && month <= 12 && day >= 1 && day <= daysInMonth[month - 1]
                ? { state: 'valid', message: 'Birthdate format is valid.' }
                : { state: 'invalid', message: 'Enter a valid calendar date in YYYY-MM-DD format.' };
        } else if (field === 'year_level') {
            result = /^[1-6]$/.test(value)
                ? { state: 'valid', message: 'Year Level is valid.' }
                : { state: 'invalid', message: 'Enter one digit from 1 to 6.' };
        } else if (field === 'contact_number') {
            const allowedCharacters = /^[\d\s()+.\-]+$/.test(value);
            const digits = value.replace(/\D/g, '');
            const validMobile = /^9\d{9}$/.test(digits) || /^09\d{9}$/.test(digits);
            result = value === '12345678910' || (allowedCharacters && validMobile)
                ? { state: 'valid', message: /^09\d{9}$/.test(digits) ? 'Valid number; it will be standardized when saved.' : 'Contact Number is valid.' }
                : { state: 'invalid', message: 'Enter one mobile number starting with 09, or the prescribed placeholder.' };
        } else if (field === 'email') {
            const normalizedEmail = value.replace(/\s+/g, '').toLowerCase();
            result = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalizedEmail)
                ? { state: 'valid', message: 'Email format is valid.' }
                : { state: 'invalid', message: 'Enter a valid email address or the prescribed placeholder.' };
        } else if (field === 'hei_name') {
            result = value !== ''
                ? { state: 'valid', message: 'Institution name is present.' }
                : { state: 'empty', message: '' };
        } else if (value === '') {
            result = { state: 'empty', message: '' };
        }

        if (
            result.state === 'valid'
            && uniqueFields.has(field)
            && !(field === 'lrn' && value === '0')
        ) {
            if (getDuplicateCount(field, value) > 1) {
                return { state: 'invalid', message: `Duplicate ${field === 'lrn' ? 'LRN' : 'Student ID'} on this page.`, requiresServerCheck: false };
            }

            const changedFromServerValue = value !== control.defaultValue.trim();
            result.requiresServerCheck = changedFromServerValue;

            if (result.requiresServerCheck) {
                result.message = 'Format is valid; save to verify uniqueness across the workbook.';
            } else if (hadServerDuplicate) {
                return { state: 'invalid', message: `Duplicate ${field === 'lrn' ? 'LRN' : 'Student ID'}; manual verification required.`, requiresServerCheck: false };
            }
        }

        return result;
    };

    const updateField = (control) => {
        const result = getFieldResult(control);
        const field = control.dataset.validationField;
        const wrapper = control.closest('[data-review-field]');
        const feedback = wrapper?.querySelector('[data-field-feedback]');
        const icon = feedback?.querySelector('[data-field-feedback-icon]');
        const message = feedback?.querySelector('[data-field-feedback-message]');
        const styles = fieldStyles[result.state];

        control.classList.remove(...baseInputStyles);
        control.classList.add(...styles.input);
        control.dataset.validationState = result.state;
        control.setAttribute('aria-invalid', String(result.state === 'invalid'));

        if (feedback instanceof HTMLElement) {
            feedback.classList.remove('hidden', 'flex', ...feedbackTextStyles);
            feedback.classList.add(result.state === 'empty' ? 'hidden' : 'flex', styles.feedback[0]);
        }

        if (icon instanceof HTMLElement) {
            icon.classList.remove(...feedbackIconStyles);
            icon.classList.add(styles.feedback[1]);
            icon.textContent = styles.icon;
        }

        if (message instanceof HTMLElement) {
            message.textContent = result.message;
            const value = control.value.trim();
            const showMessage = result.state === 'invalid'
                || result.state === 'pending'
                || result.requiresServerCheck
                || (field === 'lrn' && value === '0')
                || (['philsys_id', 'fourps_id'].includes(field) && value !== '')
                || (field === 'contact_number' && /^09\d{9}$/.test(value.replace(/\D/g, '')));

            message.classList.toggle('sr-only', !showMessage);
        }

        return result;
    };

    const hasChanged = (control) => {
        if (control instanceof HTMLInputElement && control.type === 'checkbox') {
            return control.checked !== control.defaultChecked;
        }

        if (control instanceof HTMLSelectElement) {
            return control.value !== [...control.options].find((option) => option.defaultSelected)?.value;
        }

        return control.value !== control.defaultValue;
    };

    const updateRecordIndicators = (row) => {
        const rowControls = [...row.querySelectorAll('[data-validation-field]')];
        const results = rowControls.map((control) => updateField(control));
        const invalidResults = results.filter((result) => result.state === 'invalid');
        const needsUniqueCheck = results.some((result) => result.requiresServerCheck);
        const isDirty = [
            ...rowControls,
            ...row.querySelectorAll('[data-hei-verified], [data-hei-source]'),
        ].some(hasChanged);
        const summary = row.querySelector('[data-record-review-indicator]');
        const summaryIcon = row.querySelector('[data-record-review-icon]');
        const summaryMessage = row.querySelector('[data-record-review-message]');
        const statusBadge = row.querySelector('[data-record-status-badge]');
        const issueList = row.querySelector('[data-record-issue-list]');

        if (!(summary instanceof HTMLElement) || !(summaryIcon instanceof HTMLElement) || !(summaryMessage instanceof HTMLElement) || !(statusBadge instanceof HTMLElement) || !(issueList instanceof HTMLElement)) {
            return;
        }

        let state = 'valid';
        let statusMessage = 'Clear';
        let badgeMessage = 'FULLY VALIDATED';

        if (invalidResults.length > 0) {
            state = 'invalid';
            statusMessage = `${invalidResults.length} field${invalidResults.length === 1 ? '' : 's'} need review`;
            badgeMessage = 'NEEDS REVIEW';
        } else if (needsUniqueCheck) {
            state = 'pending';
            statusMessage = 'Save to verify uniqueness';
            badgeMessage = 'CHECK PENDING';
        } else if (isDirty) {
            statusMessage = 'Looks good — save changes';
            badgeMessage = 'READY TO SAVE';
        }

        const styles = fieldStyles[state];
        summary.classList.remove(...feedbackTextStyles);
        summary.classList.add(styles.feedback[0]);
        summaryIcon.classList.remove(...feedbackIconStyles);
        summaryIcon.classList.add(styles.feedback[1]);
        summaryIcon.textContent = styles.icon;
        summaryMessage.textContent = statusMessage;
        statusBadge.classList.remove('status-badge-error', 'status-badge-warning', 'status-badge-success');
        statusBadge.classList.add(
            state === 'invalid' ? 'status-badge-error' : state === 'pending' ? 'status-badge-warning' : 'status-badge-success',
        );
        statusBadge.textContent = badgeMessage;
        issueList.replaceChildren();

        invalidResults.forEach((result) => {
            const item = document.createElement('li');
            const marker = document.createElement('span');
            const message = document.createElement('span');

            item.className = 'flex items-start gap-1.5';
            marker.setAttribute('aria-hidden', 'true');
            marker.className = 'font-bold';
            marker.textContent = '!';
            message.textContent = result.message;
            item.append(marker, message);
            issueList.append(item);
        });

        issueList.classList.toggle('hidden', invalidResults.length === 0);
    };

    const updateValidationIndicators = () => {
        workbookReviewForm.querySelectorAll('[data-record-review]').forEach(updateRecordIndicators);
    };

    const autosaveStatus = workbookReviewForm.querySelector('[data-autosave-status]');
    const autosaveDelay = 900;
    const statusClasses = ['text-slate-600', 'text-amber-800', 'text-green-700', 'text-red-700'];
    let autosaveTimer = null;
    let autosaveDirty = false;
    let autosaveInFlight = false;
    let autosavePromise = null;
    let pendingNavigation = null;
    let allowNativeSubmit = false;
    const saveButton = workbookReviewForm.querySelector('[data-save-review-button]');

    const setAutosaveStatus = (message, tone = 'neutral') => {
        if (!(autosaveStatus instanceof HTMLElement)) {
            return;
        }

        const toneClass = {
            neutral: 'text-slate-600',
            pending: 'text-amber-800',
            success: 'text-green-700',
            error: 'text-red-700',
        }[tone];

        autosaveStatus.classList.remove(...statusClasses);
        autosaveStatus.classList.add(toneClass);
        autosaveStatus.textContent = message;
    };

    const readSubmittedRows = (formData) => {
        const rows = {};

        for (const [name, value] of formData.entries()) {
            const match = /^rows\[(\d+)\]\[([a-z_]+)\]$/.exec(name);

            if (!match) {
                continue;
            }

            rows[match[1]] ??= {};
            rows[match[1]][match[2]] = String(value);
        }

        return rows;
    };

    const updateControlBaseline = (control, value) => {
        control.value = value;

        if (control instanceof HTMLInputElement || control instanceof HTMLTextAreaElement) {
            control.defaultValue = value;
        } else if (control instanceof HTMLSelectElement) {
            [...control.options].forEach((option) => {
                option.defaultSelected = option.value === value;
            });
        }
    };

    const applySavedResponse = (records, submittedRows) => {
        Object.entries(records ?? {}).forEach(([recordIndex, savedRecord]) => {
            const row = [...workbookReviewForm.querySelectorAll('[data-record-review]')]
                .find((record) => record.dataset.recordIndex === recordIndex);

            if (!(row instanceof HTMLElement) || !savedRecord || typeof savedRecord.values !== 'object') {
                return;
            }

            const submittedValues = submittedRows[recordIndex] ?? {};
            const controls = [...row.querySelectorAll('[data-validation-field]')];
            const unchangedFields = new Set();

            controls.forEach((control) => {
                const field = control.dataset.validationField;

                if (!field || submittedValues[field] !== control.value || !Object.hasOwn(savedRecord.values, field)) {
                    return;
                }

                unchangedFields.add(field);
                const savedValue = String(savedRecord.values[field] ?? '');
                const fieldIssues = (savedRecord.issues ?? [])
                    .filter((issue) => issue.field === field)
                    .map((issue) => issue.code);

                updateControlBaseline(control, savedValue);
                control.dataset.serverIssues = fieldIssues.join(',');

                if (field === 'birthdate') {
                    const picker = row.querySelector('[data-birthdate-picker]');

                    if (picker instanceof HTMLInputElement) {
                        picker.value = savedValue;
                    }
                }
            });

            const studentNameControl = controls.find((control) => control.dataset.validationField === 'student_name');
            const heiNameControl = controls.find((control) => control.dataset.validationField === 'hei_name');
            const studentIdSummary = row.querySelector('[data-record-student-id]');
            const studentNameSummary = row.querySelector('[data-record-student-name]');
            const philsysIdSummary = row.querySelector('[data-record-philsys-id]');
            const heiNameSummary = row.querySelector('[data-record-hei-name]');
            const heiUiidSummary = row.querySelector('[data-record-hei-uiid]');
            const heiUiidInput = row.querySelector('[data-record-hei-uiid-input]');

            if (
                studentIdSummary instanceof HTMLElement
                && unchangedFields.has('student_id')
            ) {
                studentIdSummary.textContent = `Row ${studentIdSummary.dataset.sourceRow} · ${savedRecord.values.student_id || 'No Student ID'}`;
            }

            if (
                studentNameSummary instanceof HTMLElement
                && studentNameControl instanceof HTMLElement
                && unchangedFields.has('student_name')
            ) {
                const nameTextNode = [...studentNameSummary.childNodes]
                    .find((node) => node.nodeType === Node.TEXT_NODE);
                const displayName = savedRecord.display_name || 'Not provided in file';

                if (nameTextNode instanceof Text) {
                    nameTextNode.textContent = ` ${displayName}`;
                }

                studentNameSummary.title = savedRecord.display_name || 'Name not provided in uploaded file';
            }

            if (philsysIdSummary instanceof HTMLElement && unchangedFields.has('philsys_id')) {
                const philsysId = String(savedRecord.values.philsys_id ?? '');
                philsysIdSummary.textContent = philsysId || 'Not listed';
                philsysIdSummary.classList.toggle('font-semibold', philsysId === '');
                philsysIdSummary.classList.toggle('text-amber-800', philsysId === '');
                philsysIdSummary.classList.toggle('text-navy-950', philsysId !== '');
            }

            if (
                heiNameControl instanceof HTMLElement
                && unchangedFields.has('hei_name')
                && typeof savedRecord.values.hei_name === 'string'
            ) {
                const heiName = savedRecord.values.hei_name;

                if (heiNameSummary instanceof HTMLElement) {
                    heiNameSummary.textContent = heiName || 'Not listed in file';
                    heiNameSummary.classList.toggle('font-semibold', heiName === '');
                    heiNameSummary.classList.toggle('text-amber-800', heiName === '');
                    heiNameSummary.classList.toggle('text-navy-950', heiName !== '');
                }

                if (heiUiidSummary instanceof HTMLElement && typeof savedRecord.values.hei_reference === 'string') {
                    heiUiidSummary.textContent = savedRecord.values.hei_reference || 'Not listed';
                }

                if (heiUiidInput instanceof HTMLInputElement && typeof savedRecord.values.hei_reference === 'string') {
                    updateControlBaseline(heiUiidInput, savedRecord.values.hei_reference);
                }
            }

            updateRecordIndicators(row);

            if (!autosaveDirty && savedRecord.status === 'FULLY VALIDATED') {
                row.open = false;
            }
        });
    };

    const saveReview = () => {
        if (autosaveInFlight) {
            return autosavePromise;
        }

        if (!autosaveDirty) {
            return Promise.resolve(true);
        }

        const submittedForm = new FormData(workbookReviewForm);
        const submittedRows = readSubmittedRows(submittedForm);
        autosaveDirty = false;
        autosaveInFlight = true;
        setAutosaveStatus('Saving your changes…', 'pending');

        autosavePromise = (async () => {
            let saved = false;

            try {
                const response = await fetch(workbookReviewForm.action, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: submittedForm,
                });
                let result = null;

                try {
                    result = await response.json();
                } catch {
                    result = null;
                }

                if (!response.ok || result?.saved !== true) {
                    const validationMessage = Object.values(result?.errors ?? {})
                        .flat()
                        .find((message) => typeof message === 'string');

                    throw new Error(validationMessage ?? result?.message ?? `Save failed (${response.status}).`);
                }

                applySavedResponse(result.records, submittedRows);
                saved = true;

                if (autosaveDirty) {
                    setAutosaveStatus('Saving your latest edits…', 'pending');
                } else if (result.summary?.needs_review === 0) {
                    setAutosaveStatus('All records are saved and fully validated. The workbook is ready for export.', 'success');
                } else {
                    setAutosaveStatus(`Saved automatically at ${new Date().toLocaleTimeString()}.`, 'success');
                }
            } catch (error) {
                console.error('Unable to autosave workbook review.', error);
                autosaveDirty = true;
                setAutosaveStatus(
                    error instanceof Error ? `Autosave failed: ${error.message} Use Save all changes to retry.` : 'Autosave failed. Use Save all changes to retry.',
                    'error',
                );
            } finally {
                autosaveInFlight = false;
                autosavePromise = null;

                if (saved && autosaveDirty) {
                    autosaveTimer = window.setTimeout(saveReview, 0);
                } else if (pendingNavigation !== null) {
                    if (saved) {
                        const navigate = pendingNavigation;
                        pendingNavigation = null;
                        navigate();
                    } else {
                        pendingNavigation = null;
                    }
                }
            }

            return saved;
        })();

        return autosavePromise;
    };

    const scheduleAutosave = () => {
        autosaveDirty = true;
        setAutosaveStatus('Unsaved edits — saving shortly…', 'pending');
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(saveReview, autosaveDelay);
    };

    workbookReviewForm.addEventListener('input', updateValidationIndicators);
    workbookReviewForm.addEventListener('change', updateValidationIndicators);
    workbookReviewForm.addEventListener('input', scheduleAutosave);
    workbookReviewForm.addEventListener('change', scheduleAutosave);
    workbookReviewForm.addEventListener('submit', (event) => {
        if (allowNativeSubmit) {
            allowNativeSubmit = false;
            return;
        }

        event.preventDefault();
        window.clearTimeout(autosaveTimer);
        pendingNavigation = null;

        const submitAllChanges = () => {
            window.clearTimeout(autosaveTimer);
            autosaveDirty = false;
            setAutosaveStatus('Submitting all changes…', 'pending');
            allowNativeSubmit = true;

            if (saveButton instanceof HTMLButtonElement) {
                workbookReviewForm.requestSubmit(saveButton);
            } else {
                workbookReviewForm.requestSubmit();
            }
        };

        if (autosaveInFlight && autosavePromise !== null) {
            setAutosaveStatus('Finishing the current save before submitting…', 'pending');
            void autosavePromise.finally(submitAllChanges);

            return;
        }

        submitAllChanges();
    });

    document.addEventListener('click', (event) => {
        if (!(event.target instanceof Element) || (!autosaveDirty && !autosaveInFlight)) {
            return;
        }

        const link = event.target.closest('a[href]');

        if (
            !(link instanceof HTMLAnchorElement)
            || link.origin !== window.location.origin
            || (link.target !== '' && link.target !== '_self')
        ) {
            return;
        }

        const target = new URL(link.href);

        if (target.pathname === window.location.pathname && target.search === window.location.search) {
            return;
        }

        event.preventDefault();
        pendingNavigation = () => window.location.assign(link.href);
        window.clearTimeout(autosaveTimer);
        void saveReview();
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.method === 'dialog' || form === workbookReviewForm || (!autosaveDirty && !autosaveInFlight)) {
            return;
        }

        event.preventDefault();
        const submitter = event.submitter;
        pendingNavigation = () => submitConfirmedForm(form, submitter);
        window.clearTimeout(autosaveTimer);
        void saveReview();
    });

    window.addEventListener('beforeunload', (event) => {
        if (!autosaveDirty && !autosaveInFlight) {
            return;
        }

        event.preventDefault();
        event.returnValue = '';
    });
}
