/**
 * CareShield Interactive Frontend Helpers
 */
document.addEventListener('DOMContentLoaded', () => {
  // 1. Live Age Preview on Add/Edit Patient DOB Input
  const dobInput = document.getElementById('dobInput');
  const agePreview = document.getElementById('agePreview');
  const patientTypeSelect = document.getElementById('patientTypeSelect');

  if (dobInput && agePreview) {
    const updateAge = () => {
      if (!dobInput.value) {
        agePreview.textContent = 'Select date of birth to auto-calculate age';
        return;
      }
      const dob = new Date(dobInput.value + 'T00:00:00');
      const now = new Date();
      if (isNaN(dob.getTime()) || dob > now) {
        agePreview.textContent = 'Date of birth cannot be in the future';
        return;
      }
      const diffMs = now - dob;
      const totalDays = Math.floor(diffMs / (1000 * 60 * 60 * 24));
      const years = Math.floor(totalDays / 365.25);
      const months = Math.floor((totalDays % 365.25) / 30.4375);

      let label = '';
      if (years >= 2) {
        label = `${years} yrs${months > 0 ? ', ' + months + ' mo' : ''}`;
      } else if (years === 1) {
        label = `${12 + months} months`;
      } else if (months >= 1) {
        label = `${months} months`;
      } else {
        label = `${totalDays} days`;
      }
      agePreview.innerHTML = `<i class="bi bi-calendar-check me-1 text-primary"></i> Calculated Age: <strong>${label}</strong>`;

      if (patientTypeSelect) {
        patientTypeSelect.value = years >= 18 ? 'adult' : 'child';
      }
    };
    dobInput.addEventListener('change', updateAge);
    updateAge();
  }

  // 2. Generic Table Search Filter
  document.querySelectorAll('[data-table-filter]').forEach((input) => {
    const targetSelector = input.getAttribute('data-table-filter');
    const table = document.querySelector(targetSelector);
    if (!table) return;
    input.addEventListener('input', () => {
      const q = input.value.trim().toLowerCase();
      table.querySelectorAll('tbody tr').forEach((row) => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(q) ? '' : 'none';
      });
    });
  });

  // 3. Auto-calculate Total Available Doses on Inventory Modal/Form
  const vialsInput = document.getElementById('vialsCountInput');
  const dosesPerVialInput = document.getElementById('dosesPerVialInput');
  const totalDosesPreview = document.getElementById('totalDosesPreview');
  if (vialsInput && dosesPerVialInput && totalDosesPreview) {
    const calcDoses = () => {
      const v = parseInt(vialsInput.value || '0', 10);
      const d = parseInt(dosesPerVialInput.value || '0', 10);
      totalDosesPreview.textContent = `${Math.max(0, v * d)} doses`;
    };
    vialsInput.addEventListener('input', calcDoses);
    dosesPerVialInput.addEventListener('input', calcDoses);
    calcDoses();
  }
});
