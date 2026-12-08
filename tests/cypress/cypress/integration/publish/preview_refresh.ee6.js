/// <reference types="Cypress" />

context('Live Preview refresh ordering', () => {
    const openEditEntry = () => {
        cy.authVisit('admin.php?/cp/publish/edit/entry/1');
        cy.get('button[rel="live-preview"]').should('exist').and('not.be.disabled');
        cy.get('body').then(($body) => {
            if ($body.find('.app-notice .js-notice-dismiss').length) {
                cy.get('.app-notice .js-notice-dismiss').click({multiple: true, force: true});
            }
        });
        cy.get('button[rel="live-preview"]').should('be.visible');
    };

    before(() => {
        cy.task('db:seed', null, {log: false});
        cy.task('db:query', "UPDATE exp_channels SET allow_preview = 'y', preview_url = 'news' WHERE channel_id = 1", {log: false});
    });

    it('renders only the latest edit when older responses arrive after newer ones', () => {
        openEditEntry();
        cy.clock();
        cy.window().then((win) => {
            const $ = win.jQuery;
            const frame = $('iframe.live-preview__frame');
            const token = frame.data('token');
            const tokenUrl = frame.data('token-url');
            const previewUrl = frame.data('url');
            const refresh = $.Deferred();
            const previews = [];
            let refreshCount = 0;
            const originalAjax = $.ajax;

            frame.data('token', '');
            cy.stub($, 'ajax').callsFake(function(options) {
                if (options.url === tokenUrl) {
                    refreshCount++;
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

            $('input[name="title"]').val('Edition A');
            $('button[rel="live-preview"]').trigger('click');
            cy.tick(0);
            cy.then(() => edit('Edition B'));
            cy.tick(0);
            cy.then(() => {
                expect(refreshCount).to.equal(1);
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

    it('shares a single in-flight refresh across edits A, B, and C and sends only C', () => {
        openEditEntry();
        cy.clock();
        cy.window().then((win) => {
            const $ = win.jQuery;
            const frame = $('iframe.live-preview__frame');
            const token = frame.data('token');
            const tokenUrl = frame.data('token-url');
            const previewUrl = frame.data('url');
            const refresh = $.Deferred();
            const previews = [];
            let refreshCount = 0;
            const originalAjax = $.ajax;

            frame.data('token', '');
            cy.stub($, 'ajax').callsFake(function(options) {
                if (options.url === tokenUrl) {
                    refreshCount++;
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

            $('input[name="title"]').val('Edition A');
            $('button[rel="live-preview"]').trigger('click');
            cy.tick(0);
            cy.then(() => edit('Edition B'));
            cy.tick(0);
            cy.then(() => edit('Edition C'));
            cy.tick(0);
            cy.then(() => {
                expect(refreshCount).to.equal(1);
                expect(previews).to.have.length(0);
                refresh.resolve({token});
                expect(previews).to.have.length(1);
                expect(new URLSearchParams(previews[0].data).get('title')).to.equal('Edition C');
                previews[0].complete({status: 200, responseText: '<h1>Edition C</h1>'});
                expect(frame[0].contentDocument.querySelector('h1').textContent).to.equal('Edition C');
            });
        });
    });

    it('retries once after a 403 and preserves scroll position', () => {
        openEditEntry();
        cy.clock();
        cy.window().then((win) => {
            const $ = win.jQuery;
            const frame = $('iframe.live-preview__frame');
            const token = frame.data('token');
            const tokenUrl = frame.data('token-url');
            const previewUrl = frame.data('url');
            const refreshes = [];
            const previews = [];
            const originalAjax = $.ajax;

            cy.stub($, 'ajax').callsFake(function(options) {
                if (options.url === tokenUrl) {
                    const deferred = $.Deferred();
                    refreshes.push(deferred);
                    return deferred;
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
            cy.then(() => {
                expect(previews).to.have.length(1);
                previews[0].complete({
                    status: 200,
                    responseText: '<html><body style="margin:0"><div style="height:2400px"><h1>Initial</h1></div></body></html>'
                });
                frame[0].contentWindow.scrollTo(0, 240);
                expect(frame[0].contentWindow.scrollY).to.equal(240);

                edit('Retried');
            });
            cy.tick(0);
            cy.then(() => {
                expect(previews).to.have.length(2);
                previews[1].complete({status: 403, responseText: 'Forbidden'});
                expect(refreshes).to.have.length(1);
                refreshes[0].resolve({token});
                expect(previews).to.have.length(3);
                expect(new URLSearchParams(previews[2].data).get('title')).to.equal('Retried');
                previews[2].complete({
                    status: 200,
                    responseText: '<html><body style="margin:0"><div style="height:2400px"><h1>Retried</h1></div></body></html>'
                });
            });
            cy.tick(250);
            cy.then(() => {
                expect(frame[0].contentDocument.querySelector('h1').textContent).to.equal('Retried');
                expect(frame[0].contentWindow.scrollY).to.equal(240);

                edit('Still Forbidden');
            });
            cy.tick(0);
            cy.then(() => {
                expect(previews).to.have.length(4);
                previews[3].complete({status: 403, responseText: 'Forbidden 1'});
                expect(refreshes).to.have.length(2);
                refreshes[1].resolve({token});
                expect(previews).to.have.length(5);
                previews[4].complete({status: 403, responseText: 'Forbidden 2'});
                expect(refreshes).to.have.length(2);
                expect(previews).to.have.length(5);
            });
        });
    });

    it('renders a live preview against the installed site with a signed token', () => {
        openEditEntry();
        cy.get('button[rel="live-preview"]').click();
        cy.get('iframe.live-preview__frame').should(($iframe) => {
            const doc = $iframe[0].contentDocument;
            expect(doc).to.exist;
            expect(doc.body.textContent).to.include('Getting to Know ExpressionEngine');
            expect(doc.body.textContent).to.not.include('unauthorized');
            expect(doc.body.textContent).to.not.include('preview_domain_error_instructions');
        });
        cy.get('.live-preview__form-content input[name="title"]').clear().type('Live Preview Updated Title');
        cy.window().then((win) => {
            win.jQuery(win.document).trigger('entry:preview', [0]);
        });
        cy.get('iframe.live-preview__frame').should(($iframe) => {
            const doc = $iframe[0].contentDocument;
            expect(doc.body.textContent).to.include('Live Preview Updated Title');
        });
    });
});
