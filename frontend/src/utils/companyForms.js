export function employeeContact(form) {
  const fields = new FormData(form)
  return { name: fields.get('name').trim(), email: fields.get('email').trim(), phone: fields.get('phone').trim() || null }
}
