/// <reference types="Cypress" />

context('Live Preview', () => {
    beforeEach(() => {
        cy.task('db:seed', null, {log: false});
        cy.task('db:query', "UPDATE exp_channels SET allow_preview = 'y', preview_url = 'news/index/1' WHERE channel_id = 1", {log: false});
        cy.authVisit('admin.php?/cp/publish/edit/entry/1');
        cy.get('button[rel="live-preview"]').should('be.visible');
        cy.clock();
    });

    it('cancels a pending render without an uncaught error when closed', () => {
        cy.window().then((win) => {
            const $ = win.jQuery;
            const frame = $('iframe.live-preview__frame');
            const previewUrl = frame.data('url');
            const send = cy.stub();
            const abort = cy.stub();
            frame.data('token-url', '');

            $.ajaxTransport('+html', (options) => {
                if (options.url === previewUrl) {
                    return {send, abort};
                }
            });

            $('button[rel="live-preview"]').trigger('click');
            cy.tick(0);
            cy.then(() => {
                expect(send).to.have.been.calledOnce;
                $('.js-close-live-preview').trigger('click');
                expect(abort).to.have.been.calledOnce;
            });
            cy.tick(10);
        });
    });

    it('renders only the latest edit while refreshing a token', () => {
        cy.window().then((win) => {
            const $ = win.jQuery;
            const frame = $('iframe.live-preview__frame');
            const token = frame.data('token');
            const tokenUrl = frame.data('token-url');
            const previewUrl = frame.data('url');
            const refresh = $.Deferred();
            const previews = [];
            const originalAjax = $.ajax;
            frame.data('token', '');
            cy.stub($, 'ajax').callsFake(function(options) {
                if (options.url === tokenUrl) {
                    return refresh;
                }
                if (options.url === previewUrl) {
                    previews.push(options);
                    return {abort() { options.complete({status: 0}); }};
                }
                return originalAjax.apply(this, arguments);
            });

            const edit = (title) => {
                $('input[name="title"]').val(title);
                $(win.document).trigger('entry:preview', [0]);
            };
            $('button[rel="live-preview"]').trigger('click');
            cy.tick(0);
            cy.then(() => edit('Edition B'));
            cy.tick(0);
            cy.then(() => {
                expect(previews).to.have.length(0);
                refresh.resolve({token});
                expect(previews).to.have.length(1);
                expect(new URLSearchParams(previews[0].data).get('title')).to.equal('Edition B');
                edit('Edition C');
            });
            cy.tick(0);
            cy.then(() => {
                expect(previews).to.have.length(2);
                expect(new URLSearchParams(previews[1].data).get('title')).to.equal('Edition C');
                previews[1].complete({status: 200, responseText: '<h1>Edition C</h1>'});
                previews[0].complete({status: 200, responseText: '<h1>Edition B</h1>'});
                expect(frame[0].contentDocument.querySelector('h1').textContent).to.equal('Edition C');
            });
        });
    });
});
