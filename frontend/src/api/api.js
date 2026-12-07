// Basisadresse der API. Ein relativer Wert wie "api/" würde vom aktuellen Pfad aus aufgelöst
// (auf /mein-garten/rechnungen ergäbe das /mein-garten/api/...), daher immer absolut machen.
const RAW_API_URL = import.meta.env.VITE_API_URL || '/api/';
const BASE_URL = (/^(https?:)?\/\//.test(RAW_API_URL) || RAW_API_URL.startsWith('/') ? RAW_API_URL : '/' + RAW_API_URL)
    .replace(/\/?$/, '/');

export class ApiError extends Error{
    // errors: Fehlermeldungen je Eingabefeld bei Validierungsfehlern (400), z. B. { zip: 'Bitte 5 Ziffern angeben' }
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}


async function request(endpoint, {body, headers, ...rest} = {}) {
    
    const response = await fetch(`${BASE_URL}${endpoint}`, {

        ...rest,
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': sessionStorage.getItem('csrf') ?? '',
            ...headers,
        },
        credentials: 'include',
        body: body ? JSON.stringify(body) : undefined,
    });

    // Session abgelaufen oder nicht autorisiert
    if (response.status === 401) {
        sessionStorage.removeItem('csrf');
        window.location.href = '/login';
        return;
    }

    let data;
    try {
        data = await response.json();
    }
    catch (error) {
        throw new ApiError('Serverfehler', response.status);
    }

    if (data.error) {
        throw new ApiError(data.message, data.statuscode, data.response?.errors ?? {});
    }
    
    return data.response;
}

// Hilfsfunktion: { status: 'frei', full: true } -> "?status=frei&full=true"
// Leere Werte (undefined, null, '') werden weggelassen.
function query(params = {}) {
    const filtered = Object.entries(params).filter(
        ([, value]) => value !== undefined && value !== null && value !== ''
    );
    const search = new URLSearchParams(filtered).toString();
    return search ? '?' + search : '';
}

const get = (path) => request(path, {method: 'GET'});
const post = (path, body) => request(path, {method: 'POST', body});
const put = (path, body) => request(path, {method: 'PUT', body});
const del = (path, body) => request(path, {method: 'DELETE', body});


//Auth

export async function me() {
    const data = await get('auth/me');
    sessionStorage.setItem('csrf', data.csrf_token);
    return data.user;
}

export async function register(userData) {
    const data = await post('auth/register', userData);
    sessionStorage.setItem('csrf', data.csrf_token);
    return data.user;
}

export async function login(userData) {
    const data = await post('auth/login', userData);
    sessionStorage.setItem('csrf', data.csrf_token);
    return data.user;
}

export const acceptRules = () => post('auth/regeln');

export async function logout() {
    await post('auth/logout');
    sessionStorage.removeItem('csrf');
    await me();
}

//Profil

export const getProfile = () => get('profile');
export const updateProfile = (profileData) => put('profile', profileData);
export const changePassword = (oldPassword, newPassword) =>
    put('profile/password', { old_password: oldPassword, new_password: newPassword });

//Parzellen

// params: { status: 'frei', full: true }
export const getParcels = (params) => get('parcels' + query(params));
export const getParcel = (id, params) => get(`parcels/${id}` + query(params));
export const createParcel = (parcelData) => post('parcels', parcelData);
export const updateParcel = (id, parcelData) => put(`parcels/${id}`, parcelData);
export const deleteParcel = (id) => del(`parcels/${id}`);
// Vorstand: Benachrichtigung an den Pächter der Parzelle. data: { type, title, body? }
export const sendParcelNotification = (parcelId, data) => post(`parcels/${parcelId}/notifications`, data);
// Pflichtstunden des Pächters im laufenden Jahr: { year, hours, required }
export const getParcelWorkHours = (parcelId) => get(`parcels/${parcelId}/arbeitsstunden`);
export const setParcelWorkHours = (parcelId, hours) => put(`parcels/${parcelId}/arbeitsstunden`, { hours });
export const releaseParcel = (id) => post(`parcels/${id}/release`);

//Warteliste

export const getWaitlist = (params) => get('waitlist' + query(params));                       // Vorstand: alle Einträge
export const getMyWaitlistEntry = () => get('waitlist/my');                                   // eigener (jüngster) Eintrag oder null
// wishes: { pref_min_size?, pref_max_size?, wants_water?, wants_power?, wants_hut? }
export const applyToWaitlist = (wishes) => post('waitlist', wishes);
export const withdrawApplication = (id) => post(`waitlist/${id}/withdraw`);
export const offerParcel = (id, parcelId) => post(`waitlist/${id}/offer`, { parcel_id: parcelId });   // Vorstand
export const acceptOffer = (id) => post(`waitlist/${id}/accept`);                             // -> { lease, parcel, user }
export const declineOffer = (id) => post(`waitlist/${id}/decline`);

//Pachtverträge

export const getMyLeases = () => get('leases/my');
// params: { parcel_id: 12, user_id: 5, active: true }
export const getLeases = (params) => get('leases' + query(params));
export const createLease = (leaseData) => post('leases', leaseData);
export const terminateLease = (id, endDate) => put(`leases/${id}/terminate`, { end_date: endDate });

//Mitglieder

// Vorstand: Mitgliederverwaltung. params: { search: 'schulz', role: 'bewerber', blocked: true }
export const getUsers = (params) => get('admin/users' + query(params));
export const changeUserRole = (id, role) => put(`admin/users/${id}/role`, { role });
export const blockUser = (id) => post(`admin/users/${id}/block`);
export const unblockUser = (id) => post(`admin/users/${id}/unblock`);

//Zähler


export const getMyMeters = () => get('mein-garten/zaehler');
export const addMeterReading = (meterId, value) =>
    post(`mein-garten/zaehler/${meterId}/readings`, { value });

export const getInvoice = (invoiceId) => get(`mein-garten/rechnungen/${invoiceId}`);
export const getInvoices = () => get('mein-garten/rechnungen');
// Nur die URL (für <a href>): der Browser öffnet oder speichert das PDF selbst
export const invoicePdfUrl = (invoiceId, params) =>
    `${BASE_URL}mein-garten/rechnungen/${invoiceId}/pdf` + query(params);

// Vorstand: Rechnungsübersicht. params: { status: 'offen'|'bezahlt'|'storniert'|'ueberfaellig', year: 2026, search: 'schulz' }
// → { invoices: [...], summary: { count, open_total, overdue_total, paid_total } }
export const getAdminInvoices = (params) => get('admin/invoices' + query(params));
// status: 'bezahlt' | 'offen'; paidAt (optional, JJJJ-MM-TT) nur bei 'bezahlt'
export const setInvoiceStatus = (id, status, paidAt) => put(`admin/invoices/${id}/status`, { status, paid_at: paidAt });
// PDF einer beliebigen Rechnung (nur Vorstand), als Link
export const adminInvoicePdfUrl = (invoiceId, params) =>
    `${BASE_URL}admin/invoices/${invoiceId}/pdf` + query(params);

// Vorstand: Abrechnung. params: { year: 2026, parcel_id: 3 (optional) }
// → { year, issued_at, due_at, tariffs, parcels: [{ parcel_id, parcel_number, tenant_name, state, issues, invoice_number, items, total }], summary }
export const getBillingPreview = (params) => get('admin/billing' + query(params));
// Legt alle Rechnungen im Zustand "bereit" an (eine Transaktion). body: { year, parcel_id (optional) }
export const createBilling = (body) => post('admin/billing', body);

export const getMyWorkHours = () => get('mein-garten/arbeitsstunden');

export const getNotifications = () => get('mein-garten/benachrichtigungen');
export const readNotification = (id) => put(`mein-garten/benachrichtigungen/${id}/read`);
export const readAllNotifications = () => put('mein-garten/benachrichtigungen/read');


// Geräteverleih: jede Änderung liefert die aktuelle Geräteliste zurück
export const getEquipment = () => get('geraete');
export const bookEquipment = (id, startsOn, endsOn) =>
    post(`geraete/${id}/buchungen`, { starts_on: startsOn, ends_on: endsOn });
export const cancelBooking = (bookingId) => del(`geraete/buchungen/${bookingId}`);
export const createEquipment = (name, description) => post('geraete', { name, description });
export const removeEquipment = (id) => del(`geraete/${id}`);

// Schwarzes Brett (Pinnwand)
export const getPosts = (params) => get('posts' + query(params));
export const getPost = (id) => get(`posts/${id}`);
export const createPost = (postData) => post('posts', postData);
// reason (optional): Begründung, wenn der Vorstand einen fremden Beitrag entfernt; der Autor wird benachrichtigt.
// → { ok: true, moderated: bool }
export const deletePost = (id, reason) => del(`posts/${id}`, reason ? { reason } : undefined);
export const updatePost = (id, postData) => put(`posts/${id}`, postData);
