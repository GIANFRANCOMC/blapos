import assert from "node:assert/strict";
import test from "node:test";
import {emptyCursorPagination} from "../../resources/js/System/Helpers/CursorPagination.js";
import {defaultCustomerRelatedFilters, customerRelatedFilters, customerRelatedFilterErrors, customerRelatedError} from "../../resources/js/System/Pages/Customers/customers/customerRelatedRecords.js";
import {fetchCustomerSubscriptions, fetchCustomerSubscription, customerSubscriptionDisplayStatus, customerSubscriptionSecondaryLabel} from "../../resources/js/System/Pages/Customers/customers/customerSubscriptions.js";
import {fetchCustomerComplaints, fetchCustomerComplaint, customerComplaintStatusLabel, customerComplaintStatusOptions} from "../../resources/js/System/Pages/Customers/customers/customerComplaints.js";

const customer = {id: 7, name: "Ágata 李", document_number: "00000123"};
const branch = {id: 2, name: "Sede Ñandú"};
const subscription = {id: 11, type: "manual", formatted_type: "Manual", status: "active", formatted_status: "Vigente", created_at: "2026-12-03 10:00:00", start_date: "2026-12-03 10:00:00", end_date: "2027-01-03 23:59:59", duration_type: "month", duration_value: 1, formatted_duration: "1 mes", attendance_limit_per_day: null, remaining_days: 31, remaining_time_label: "Quedan 31 días", plan_name: "Plan Ñandú", branch};
const complaint = {id: 13, tracking_code: "ABCD1234EFGH", type: "complaint", formatted_type: "Reclamo", status: "pending", formatted_status: "Pendiente", created_at: "2026-12-03 10:00:00", responded_at: null, branch};
const options = extra => ({baseRoute: "/customers", id: 7, origin: "https://alpha.blapos.test:8443", ...extra});
const envelope = data => ({data: {bool: true, data}});
const page = records => ({customer, page: {...emptyCursorPagination(), per_page: 10, data: records}});

for(const [resource, fetchPage, fetchDetail, row, detailKey] of [
    ["subscriptions", fetchCustomerSubscriptions, fetchCustomerSubscription, subscription, "subscription"],
    ["complaints", fetchCustomerComplaints, fetchCustomerComplaint, complaint, "complaint"]
]) {
    test(`${resource}: only the scoped endpoint and applied filters own a ten-row cursor request`, async () => {
        const calls = [], signal = new AbortController().signal;
        const transport = {get: async (url, config) => {calls.push({url, config}); return envelope(page([row]));}};
        const filters = {...defaultCustomerRelatedFilters(), status: row.status, branch_id: "2", start_date: "2024-02-29", end_date: "2026-12-03", page: 90};
        await fetchPage(options({filters, link: `/customers/7/${resource}?cursor=opaque%2Bvalue&status=other&per_page=100`}), signal, transport);
        assert.equal(calls[0].url, `https://alpha.blapos.test:8443/customers/7/${resource}`);
        assert.deepEqual(calls[0].config.params, {...customerRelatedFilters(filters), per_page: 10, cursor: "opaque+value"});
        assert.equal(calls[0].config.signal, signal);
        assert.equal(calls[0].config.headers.Accept, "application/json");
        for(const link of [`https://beta.blapos.test:8443/customers/7/${resource}?cursor=x`, `/customers/8/${resource}?cursor=x`, `/customers/7/${resource}/11?cursor=x`, `/customers/7/${resource}?cursor=x#fragment`]) await assert.rejects(fetchPage(options({link}), signal, transport), {code: "INVALID_CURSOR"});
        for(const invalid of [{baseRoute: "https://beta.blapos.test/customers"}, {baseRoute: "/customers?tenant=2"}, {id: "../8"}, {id: 0}]) await assert.rejects(fetchPage(options(invalid), signal, transport));
        assert.equal(calls.length, 1);
        await fetchPage(options(), signal, transport);
        assert.equal("branch_id" in calls[1].config.params, false, "all is a UI option, not an integer API value");
    });

    test(`${resource}: the list drops detail-only fields and rejects foreign customers, HTML and invalid pages`, async () => {
        const extra = {...row, description: "private", observation: "private", attachments: [{body: "blob"}], email: "private@example.test"};
        const result = await fetchPage(options(), null, {get: async () => envelope(page([extra]))});
        for(const key of ["description", "observation", "attachments", "email"]) assert.equal(result.page.data[0][key], undefined);
        for(const value of [{...page([row]), customer: {...customer, id: 8}}, {...page([row]), page: {...page([row]).page, pagination_type: "lengthAware"}}, page(Array.from({length: 11}, () => row)), page([{...row, id: "../2"}])]) await assert.rejects(fetchPage(options(), null, {get: async () => envelope(value)}));
        await assert.rejects(fetchPage(options(), null, {get: async () => ({data: "<!DOCTYPE html><html>Login</html>"})}), {code: "SESSION_EXPIRED"});
    });

    test(`${resource}: detail reads only the requested record and customer, with a cancellable GET`, async () => {
        const calls = [], signal = new AbortController().signal;
        const transport = {get: async (url, config) => {calls.push({url, config}); return envelope({customer, [detailKey]: {...row, description: "Texto <script>seguro</script>", observation: "Dato completo"}});}};
        const result = await fetchDetail(options({recordId: row.id}), signal, transport);
        assert.equal(result.record.id, row.id);
        assert.equal(calls[0].url, `https://alpha.blapos.test:8443/customers/7/${resource}/${row.id}`);
        assert.equal(calls[0].config.signal, signal);
        await assert.rejects(fetchDetail(options({recordId: row.id + 1}), null, transport));
        await assert.rejects(fetchDetail(options({recordId: row.id}), null, {get: async () => envelope({customer: {...customer, id: 8}, [detailKey]: row})}));
    });
}

test("complaint attachment URLs must belong to the selected tenant, customer, complaint and attachment", async () => {
    const attachment = {id: 3, file_name: "evidencia Ñandú.pdf", mime_type: "application/pdf", file_size: 42, download_url: "/customers/7/complaints/13/attachments/3/download"};
    const read = entry => fetchCustomerComplaint(options({recordId: 13}), null, {get: async () => envelope({customer, complaint: {...complaint, attachments: [entry], declared_identity_differs: true, declared_customer: {name: "Nombre original", document_number: "00000999", identity_document_type: {id: 2, name: "DNI", code: "dni"}}}})});
    const result = await read(attachment);
    assert.equal(result.record.attachments[0].download_url, "https://alpha.blapos.test:8443/customers/7/complaints/13/attachments/3/download");
    assert.equal(result.record.declared_identity_differs, true);
    assert.equal(result.record.declared_customer.document_number, "00000999");
    for(const download_url of ["https://beta.blapos.test:8443/customers/7/complaints/13/attachments/3/download", "/customers/8/complaints/13/attachments/3/download", "/customers/7/complaints/14/attachments/3/download", "/customers/7/complaints/13/attachments/4/download", "javascript:alert(1)", "/customers/7/complaints/13/attachments/3/download?tenant=2"]) await assert.rejects(read({...attachment, download_url}));
});

test("date filters accept optional bounds and leap days, without changing drafts or leaking raw errors", () => {
    for(const value of [{}, {start_date: "2024-02-29"}, {end_date: "2026-12-03"}, {start_date: "2026-12-03", end_date: "2026-12-03"}]) assert.deepEqual(customerRelatedFilterErrors(value), {});
    assert.ok(customerRelatedFilterErrors({start_date: "2026-02-29"}).start_date);
    assert.ok(customerRelatedFilterErrors({end_date: "2026-04-31"}).end_date);
    assert.ok(customerRelatedFilterErrors({start_date: "2026-12-03", end_date: "2026-12-02"}).end_date);
    const draft = {...defaultCustomerRelatedFilters(), status: " pending ", branch_id: 2, ignored: "private"};
    const snapshot = structuredClone(draft);
    assert.equal(customerRelatedFilters(draft).status, "pending");
    assert.equal(customerRelatedFilters(draft).branch_id, "2");
    assert.equal(customerRelatedFilters(draft).ignored, undefined);
    assert.deepEqual(draft, snapshot);
    for(const status of [401, 419, 403, 404, 422, 500]) assert.doesNotMatch(customerRelatedError({response: {status, data: {message: "SQLSTATE private"}}}, "las reclamaciones"), /SQLSTATE|private/);
});

test("membership validity warns about a past end date without changing its recorded state", () => {
    const record = {...subscription, remaining_days: -2, remaining_time_label: "Venció hace 2 días"}, snapshot = structuredClone(record);
    assert.deepEqual(customerSubscriptionDisplayStatus(record), {status: "inactive", formatted_status: "Fecha de fin superada"});
    assert.deepEqual(record, snapshot);
    for(const remaining_days of [0, 1, null, undefined, "", false]) assert.equal(customerSubscriptionDisplayStatus({...subscription, remaining_days}).formatted_status, "Vigente");
    assert.equal(customerSubscriptionDisplayStatus({...record, status: "canceled", formatted_status: "Anulada"}).formatted_status, "Anulada");
});

test("future memberships use the tenant calendar and canceled memberships suppress remaining time", () => {
    const future = {...subscription, start_date: "2026-12-10 09:00:00", remaining_days: 42, remaining_time_label: "Faltan 42 días"}, snapshot = structuredClone(future);
    assert.deepEqual(customerSubscriptionDisplayStatus(future, "2026-12-03"), {status: "pending", formatted_status: "Aún no inicia"});
    assert.equal(customerSubscriptionSecondaryLabel(future, "2026-12-03"), "Inicia el 10/12/2026");
    assert.equal(customerSubscriptionDisplayStatus(future, "2026-12-10").formatted_status, "Vigente");
    assert.equal(customerSubscriptionDisplayStatus(future, "2026-12-11").formatted_status, "Vigente");
    for(const asOf of [undefined, "", "2026-02-30"]) assert.equal(customerSubscriptionDisplayStatus(future, asOf).formatted_status, "Vigente", "missing/invalid server dates never invent the browser calendar");
    const canceled = {...future, status: "canceled", formatted_status: "Anulada"};
    assert.equal(customerSubscriptionDisplayStatus(canceled, "2026-12-03").formatted_status, "Anulada");
    assert.equal(customerSubscriptionSecondaryLabel(canceled, "2026-12-03"), "");
    assert.deepEqual(future, snapshot);
});

test("complaint labels are compact and shared with selector options without changing source values", () => {
    const options = [{code: "all", label: "Todos los estados"}, {code: "pending", label: "Aún no ha sido revisado"}, {code: "in_progress", label: "Está en proceso de atención"}, {code: "resolved", label: "Ya ha sido atendido y cerrado"}, {code: "unknown", label: "Estado original"}];
    const snapshot = structuredClone(options);
    assert.deepEqual(customerComplaintStatusOptions(options).map(option => option.label), ["Todos los estados", "Pendiente", "En atención", "Cerrada", "Estado original"]);
    for(const option of options) assert.equal(customerComplaintStatusLabel({status: option.code, formatted_status: option.label}), customerComplaintStatusOptions([option])[0].label);
    assert.equal(customerComplaintStatusLabel({status: "unknown", formatted_status: "unknown"}), "Estado desconocido");
    assert.deepEqual(options, snapshot);
});
