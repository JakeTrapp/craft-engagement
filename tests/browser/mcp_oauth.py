"""Real authorization-code/PKCE flow; tokens stay in memory and traces are disabled."""
import base64
import hashlib
import json
import os
import secrets
from urllib.parse import parse_qs, urlencode, urlparse

from playwright.sync_api import sync_playwright


def check(condition, message):
    if not condition:
        raise AssertionError(message)


def main():
    base = 'http://127.0.0.1:' + os.environ.get('ENGAGEMENT_BROWSER_PORT', '8098')
    with open(os.environ['ENGAGEMENT_BROWSER_FIXTURE']) as stream:
        fixture = json.load(stream)
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        try:
            context = browser.new_context()
            page = context.new_page()
            callback = base + '/oauth-test-callback'
            # Capture the redirect locally without needing another listening server.
            page.route(callback + '*', lambda route: route.fulfill(status=200, body='OAuth callback received'))
            registration = context.request.post(base + '/actions/oauth/register?oauthResource=mcp', data={
                'client_name': 'Engagement integration tests', 'redirect_uris': [callback],
                'token_endpoint_auth_method': 'none',
            })
            check(registration.status == 201, 'Dynamic client registration failed: ' + str(registration.status))
            client = registration.json()['client_id']
            page.goto(base + '/admin/login')
            page.wait_for_load_state('networkidle')
            page.get_by_label('Username or Email').first.fill(fixture['adminUsername'])
            page.get_by_label('Password', exact=True).first.fill(fixture['password'])
            page.get_by_role('button', name='Sign in', exact=False).click()
            page.wait_for_url(lambda url: not urlparse(url).path.startswith('/admin/login'))

            for scope in ['mcp:read', 'mcp:write', 'mcp:admin']:
                verifier = secrets.token_urlsafe(48)
                challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b'=').decode()
                state = secrets.token_urlsafe(24)
                params = {'client_id': client, 'redirect_uri': callback, 'response_type': 'code',
                          'scope': scope, 'state': state, 'code_challenge': challenge,
                          'code_challenge_method': 'S256', 'prompt': 'consent'}
                page.goto(base + '/actions/oauth/authorize?oauthResource=mcp&' + urlencode(params))
                page.wait_for_load_state('networkidle')
                check(page.get_by_role('heading', name='Authorize “Engagement integration tests”').is_visible(),
                      'Consent screen was not displayed')
                if page.locator('input[name="access"]').count():
                    page.locator('input[name="access"][value="' + scope + '"]').check()
                page.get_by_role('button', name='Authorize', exact=True).click()
                page.wait_for_url(callback + '*')
                query = parse_qs(urlparse(page.url).query)
                check(query.get('state') == [state], 'OAuth state did not round-trip')
                check('code' in query, 'Consent did not return an authorization code')
                token_params = {'grant_type': 'authorization_code', 'client_id': client,
                                'redirect_uri': callback, 'code': query['code'][0], 'code_verifier': verifier}
                token_url = base + '/actions/oauth/token?oauthResource=mcp'
                bad = context.request.post(token_url, form={**token_params, 'code_verifier': secrets.token_urlsafe(48)})
                check(bad.status >= 400, 'An incorrect PKCE verifier was accepted')
                token_response = context.request.post(token_url, form=token_params)
                check(token_response.status == 200, 'Code exchange failed: ' + str(token_response.status))
                token = token_response.json()['access_token']
                headers = {'Authorization': 'Bearer ' + token, 'Accept': 'application/json, text/event-stream'}
                endpoint = base + '/admin/mcp/auth'

                def rpc(method, params, identifier=1):
                    response = context.request.post(endpoint, headers=headers, data={
                        'jsonrpc': '2.0', 'id': identifier, 'method': method, 'params': params})
                    check(response.status == 200, 'MCP request failed: ' + str(response.status))
                    if 'mcp-session-id' in response.headers:
                        headers['Mcp-Session-Id'] = response.headers['mcp-session-id']
                    payload = response.text()
                    if payload.startswith('event:') or payload.startswith('data:'):
                        payload = next(line[6:] for line in payload.splitlines() if line.startswith('data: '))
                    return json.loads(payload)

                rpc('initialize', {'protocolVersion': '2025-03-26', 'capabilities': {},
                                   'clientInfo': {'name': 'engagement-tests', 'version': '1'}})
                headers['MCP-Protocol-Version'] = '2025-03-26'
                initialized = context.request.post(endpoint, headers=headers, data={
                    'jsonrpc': '2.0', 'method': 'notifications/initialized'})
                check(initialized.status in [200, 202, 204], 'MCP initialization notification failed')
                names = []
                cursor = None
                while True:
                    result = rpc('tools/list', {'cursor': cursor} if cursor else {})['result']
                    names.extend(tool['name'] for tool in result['tools'])
                    cursor = result.get('nextCursor')
                    if not cursor:
                        break
                check(('engagement_update_overrides' in names) == (scope != 'mcp:read'), 'Incorrect write scope discovery')
                check(('configuration_update' in names) == (scope == 'mcp:admin'), 'Incorrect admin scope discovery')
                read = rpc('tools/call', {'name': 'elements_get', 'arguments': {
                    'type': 'entries', 'id': fixture['entries']['published']['id'],
                    'fields': ['engagementRating', 'engagementLikes', 'engagementFavorites', 'iconLikes']}})
                check(not read.get('error') and not read['result'].get('isError'), 'Element read failed')
                read_text = json.dumps(read)
                check('totals' in read_text and 'favoriteCount' in read_text and 'average' in read_text,
                      'Structured engagement totals missing')
                check('sessionId' not in read_text and 'userVote' not in read_text, 'Voter data disclosed')
                changed = rpc('tools/call', {'name': 'engagement_update_overrides', 'arguments': {
                    'entryId': fixture['entries']['published']['id'], 'siteId': fixture['siteId'],
                    'fieldHandle': 'iconLikes', 'overrides': {'headingText': 'OAuth ' + scope}}})
                denied = bool(changed.get('error') or changed.get('result', {}).get('isError'))
                check(denied == (scope == 'mcp:read'), 'Incorrect write scope enforcement')
                if not denied:
                    reread = rpc('tools/call', {'name': 'elements_get', 'arguments': {
                        'type': 'entries', 'id': fixture['entries']['published']['id'], 'fields': ['iconLikes']}})
                    check('OAuth ' + scope in json.dumps(reread), 'Override did not persist across HTTP requests')
                settings = rpc('tools/call', {'name': 'configuration_update', 'arguments': {
                    'type': 'fields', 'identifier': {'id': fixture['fields']['iconLikes']},
                    'attributes': {'settings': {'allowGuestInteractions': True}}}})
                settings_denied = bool(settings.get('error') or settings.get('result', {}).get('isError'))
                check(settings_denied == (scope != 'mcp:admin'), 'Incorrect field-settings scope enforcement')
                if not settings_denied:
                    saved = rpc('tools/call', {'name': 'configuration_get', 'arguments': {
                        'type': 'fields', 'identifier': {'id': fixture['fields']['iconLikes']}}})
                    check(not saved.get('error') and not saved['result'].get('isError'), 'Field settings reload failed')
                    check('allowGuestInteractions' in json.dumps(saved), 'Field settings missing after save')
                print(scope + ': browser consent, state, PKCE rejection/exchange, MCP reads and scope checks passed')
        finally:
            browser.close()


if __name__ == '__main__':
    main()
