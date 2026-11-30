/**
 * users.js (Admin)
 * ส่งคำเชิญสร้างบัญชี Organizer/Admin ในหน้า mock
 * ทำงานเฉพาะหน้าที่มี [data-admin-users] (admin/mock/users/index.blade.php)
 * Author : 67160292 ธีรเมธ พลสาย
 * Created : 27/10/2569
 */

(() => {
  const root = document.querySelector('[data-admin-users]');
  if (!root) return;

  const inviteForm = root.querySelector('[data-account-invite-form]');
  const feedback = root.querySelector('[data-account-invite-feedback]');
  if (!inviteForm || !feedback) return;

  const roleSelect = inviteForm.querySelector('[data-invitation-role]');
  const organizationFields = inviteForm.querySelector('[data-organization-fields]');
  const organizationSelect = inviteForm.querySelector('[data-invitation-organization]');
  const organizationEmptyHint = inviteForm.querySelector('[data-organization-empty-hint]');
  const newOrganizationField = inviteForm.querySelector('[data-new-organization-field]');
  const newOrganizationName = inviteForm.querySelector('[data-new-organization-name]');
  const submitButton = inviteForm.querySelector('button[type="submit"]');

  if (!roleSelect || !organizationFields || !organizationSelect || !newOrganizationField || !newOrganizationName || !submitButton) return;

  const updateFormFields = () => {
    const isOrganizer = roleSelect.value === 'ORGANIZER';
    const isNewOrganization = isOrganizer && organizationSelect.value === 'new';

    organizationFields.hidden = !isOrganizer;
    organizationSelect.disabled = !isOrganizer;
    organizationSelect.required = isOrganizer;
    if (organizationEmptyHint) organizationEmptyHint.hidden = !isOrganizer;
    newOrganizationField.hidden = !isNewOrganization;
    newOrganizationName.disabled = !isNewOrganization;
    newOrganizationName.required = isNewOrganization;
    submitButton.textContent = isOrganizer ? 'ส่งคำเชิญ Organizer' : 'ส่งคำเชิญ Admin';
  };

  roleSelect.addEventListener('change', updateFormFields);
  organizationSelect.addEventListener('change', updateFormFields);
  updateFormFields();

  inviteForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    const originalButtonText = submitButton.textContent;
    submitButton.disabled = true;
    submitButton.textContent = 'กำลังส่ง...';
    feedback.hidden = true;
    feedback.textContent = '';

    try {
      const response = await fetch(inviteForm.action, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: new FormData(inviteForm),
      });
      const result = await response.json();

      if (!response.ok) {
        const validationMessage = result.errors
          ? Object.values(result.errors).flat()[0]
          : null;

        feedback.textContent = validationMessage || result.message || 'ส่งอีเมลเชิญไม่สำเร็จ กรุณาลองอีกครั้ง';
        feedback.dataset.state = 'error';
        feedback.setAttribute('role', 'alert');
        return;
      }

      feedback.textContent = result.message || 'ส่งอีเมลเชิญสำเร็จแล้ว';
      feedback.dataset.state = 'success';
      feedback.setAttribute('role', 'status');
      inviteForm.reset();
      updateFormFields();
    } catch {
      feedback.textContent = 'ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองอีกครั้ง';
      feedback.dataset.state = 'error';
      feedback.setAttribute('role', 'alert');
    } finally {
      feedback.hidden = false;
      submitButton.disabled = false;
      submitButton.textContent = originalButtonText;
    }
  });
})();
