const {Mixin} = Shopware;
import template from './sw-category-layout-card.html.twig';

export default {
    template,

    inject: ['nlxNeosContentApiService'],

    mixins: [
        Mixin.getByName('notification')
    ],

    data() {
        return {
            showPreviewModal: false,
            isCreatingInNeos: false,
        };
    },

    computed: {
        isNeosPage() {
            if (!this.cmsPage) {
                return false;
            }

            return this.cmsPage.extensions?.nlxNeosNode?.neosConnection;
        },

        renderContextUi() {
            const version = Shopware.Context.app.config.version;

            return /^(?:6\.7\.(?:[5-9]|\d{2,})|6\.(?:[8-9]|\d{2,})\.|[7-9]\d*\.)/.test(version);
        },
    },

    emits: [
        'modal-preview-open'
    ],

    methods: {
        openInNeos() {
            if (!this.cmsPage) {
                // this should never happen
                this.createNotificationError({
                    title: this.$tc('sw-category.base.cms.openInNeos.errorTitle'),
                    message: this.$tc('sw-category.base.cms.openInNeos.errorMessage')
                })
                return;
            }

            this.$router.push({
                name: 'nlx.neos.detail',
                params: {
                    cmsPageId: this.cmsPage.id,
                    entityId: this.category.id,
                    entityName: 'category',
                },
            });
        },

        openPreviewModal() {
            this.showPreviewModal = true;
        },

        onClosePreviewModal() {
            this.showPreviewModal = false;
        },

        createInNeos() {
            this.isCreatingInNeos = true;

            this.nlxNeosContentApiService.createNeosLayout(
                {
                    title: this.category.translated.name,
                    pageType: this.cmsPage.type
                }
            ).then((response) => {
                if (response.success && response.data.success) {
                    this.$router.push({
                        name: 'nlx.neos.detail',
                        params: {
                            cmsPageId: response.data.cmsPageId,
                            entityId: this.category.id,
                            entityName: 'category',
                        },
                    });
                    return;
                }

                if (response.success && response.data.foundPresentNode) {
                    this.createNotificationInfo({
                        title: this.$tc('sw-category.base.cms.createInNeos.infoTitle'),
                        message: this.$tc('sw-category.base.cms.createInNeos.infoMessage', {
                            layout: response.data.entityName
                        })
                    });
                    return;
                }

                this.createNotificationError({
                    title: this.$tc('sw-category.base.cms.createInNeos.errorTitle'),
                    message: response.data?.message ?? this.$tc('sw-category.base.cms.createInNeos.errorMessage')
                });
            }).finally(() => this.isCreatingInNeos = false);
        },
    },
}
