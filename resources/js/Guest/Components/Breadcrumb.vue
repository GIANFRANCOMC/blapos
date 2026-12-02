<script>
// Keep the legacy registration compatible without adding page decoration or spacing.
export default {
    name: "Breadcrumb",
    inheritAttrs: false,
    props: {
        list: {type: Array, default: () => []}
    },
    render() {
        return null;
    }
};
</script>
