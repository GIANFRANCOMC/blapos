<template>
    <section class="fg-cash-history__panel" aria-label="Movimientos y gastos">
        <section v-for="item in sources" v-show="source === item.id" :key="item.id" :aria-hidden="source !== item.id || undefined" :inert="source !== item.id || undefined">
            <LazySection v-if="visited[item.id]" ref="sections" :loader="recordsLoader" :active="active && (source === item.id || transactionSource === item.id)" :component-props="{registerId, register, baseRoute, resource: item.id, active: active && (source === item.id || transactionSource === item.id), createToken: item.id === 'miscExpenses' ? createToken : 0, transactionOpener, detailExpenseId: item.id === 'miscExpenses' ? detailExpenseId : null, canViewExpense: capabilities.expenses === true, sourceOptions: sources, sourceValue: source, sourceBusy: busy, expenseCreateAvailable: canCreateExpense, preparingExpense: transactionSource === 'miscExpenses' && busySources.miscExpenses !== true, onSelectSource: selectSource, onCreateExpense: createExpense, onFinancialChange: change => financialChange(item.id, change), onBusy: value => setBusy(item.id, value), onTransactionClosed: () => transactionClosed(item.id), onReturnList: returnList, onInspectExpense: inspectExpense}" :loading-label="item.id === 'movements' ? 'Cargando movimientos…' : 'Cargando gastos…'"/>
        </section>
    </section>
</template>
<script>
import LazySection from '@System/Components/Generics/LazySection.vue';
const RECORDS_LOADER = () => import('./CashRegisterRecordsPanel.vue');
export default {
    name: 'CashMovementsWorkspace', components: {LazySection},
    props: {registerId: {type: [String, Number], default: null}, register: Object, baseRoute: {type: String, default: '/cash-registers'}, active: Boolean, capabilities: {type: Object, default: () => ({})}, actions: {type: Object, default: () => ({})}},
    emits: ['financial-change', 'busy', 'return-list'],
    data() {return {source: '', visited: {}, createToken: 0, detailExpenseId: null, busySources: {}, transactionSource: null, transactionOpener: null};},
    computed: {
        recordsLoader() {return RECORDS_LOADER;},
        sources() {return [{id: 'movements', label: 'Movimientos de caja', allowed: this.capabilities.ledger}, {id: 'miscExpenses', label: 'Gastos', allowed: this.capabilities.expenses}].filter(item => item.allowed === true);},
        canCreateExpense() {return this.active && this.capabilities.expenses === true && this.actions.createExpense === true;},
        busy() {return this.transactionSource !== null || Object.values(this.busySources).some(value => value === true);}
    },
    watch: {capabilities: {immediate: true, deep: true, handler() {this.reconcile();}}, registerId() {this.reset();}, baseRoute() {this.reset();}, active(value) {if(!value) this.cancelRequests({preserve: true});}},
    beforeUnmount() {this.cancelRequests();},
    methods: {
        sections() {return [this.$refs.sections].flat().filter(Boolean);},
        reconcile() {
            const allowed = new Set(this.sources.map(item => item.id));
            if(this.transactionSource && !allowed.has(this.transactionSource)) {this.transactionSource = null; this.transactionOpener = null;}
            for(const section of this.sections()) if(!allowed.has(section.componentProps.resource)) section.cancelRequests();
            this.visited = Object.fromEntries(Object.entries(this.visited).filter(([id]) => allowed.has(id)));
            this.busySources = Object.fromEntries(Object.entries(this.busySources).filter(([id]) => allowed.has(id)));
            if(!allowed.has(this.source)) {this.source = this.sources[0]?.id || ''; if(this.source) this.visited = {...this.visited, [this.source]: true};}
            this.$emit('busy', this.busy);
        },
        selectSource(id) {if(this.busy || !this.sources.some(item => item.id === id) || this.source === id) return; this.detailExpenseId = null; this.source = id; this.visited = {...this.visited, [id]: true}; this.$emit('return-list', {reason: 'source', registerId: this.registerId});},
        createExpense(opener = null) {if(!this.canCreateExpense || this.busy) return; this.transactionOpener = opener || document.activeElement; this.transactionSource = 'miscExpenses'; this.visited = {...this.visited, miscExpenses: true}; this.createToken++; this.$emit('busy', true);},
        inspectExpense(id) {if(this.capabilities.expenses !== true || this.busy || !/^[1-9]\d{0,19}$/.test(String(id))) return; this.selectSource('miscExpenses'); this.detailExpenseId = id;},
        setBusy(id, value) {this.busySources = {...this.busySources, [id]: value === true}; this.$emit('busy', this.busy);},
        financialChange(source, change = {}) {
            for(const section of this.sections()) if(section.componentProps.resource !== source && (source !== 'miscExpenses' || change.cashSessionId)) section.markDirty({preserveCursor: true});
            const fromLedger = source === 'miscExpenses' && this.transactionSource === source;
            this.transactionSource = null; this.transactionOpener = null;
            if(fromLedger && !change.cashSessionId) {this.busySources = {}; this.selectSource('miscExpenses');}
            this.$emit('financial-change', change);
        },
        transactionClosed(source) {if(this.transactionSource === source) {this.transactionSource = null; this.transactionOpener = null;} this.$emit('busy', this.busy);},
        returnList(change) {this.detailExpenseId = null; this.$emit('return-list', change);},
        markDirty() {for(const section of this.sections()) section.markDirty();},
        cancelRequests(options = {}) {for(const section of this.sections()) section.cancelRequests(options); this.transactionSource = null; this.transactionOpener = null; if(!options.preserve) {this.visited = {}; this.busySources = {}; this.createToken = 0; this.detailExpenseId = null;} this.$emit('busy', false);},
        reset() {this.cancelRequests(); this.source = ''; this.reconcile();}
    }
};
</script>
