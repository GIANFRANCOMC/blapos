<script>
// Compatibility for existing entries: page context belongs to navigation and title.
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
