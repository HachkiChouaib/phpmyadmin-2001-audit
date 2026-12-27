"""Banc d'essai : lance phpMyAdmin 2.2.0 depuis une référence Git et rejoue les mêmes scénarios.
Usage : python bench.py <depot> <ref> [port_mysql]"""
import subprocess, sys, tempfile, os, re, time, shutil, urllib.request, urllib.parse, urllib.error, json, base64, socket, uuid
repo, ref = sys.argv[1], sys.argv[2]
dbport = sys.argv[3] if len(sys.argv) > 3 else '3306'
here = os.path.dirname(os.path.abspath(__file__))
tmp = tempfile.mkdtemp(prefix='pma_')
tar = subprocess.run(['git', '-C', repo, 'archive', '--format=zip', '-o', tmp + '/s.zip', ref], check=True)
shutil.unpack_archive(tmp + '/s.zip', tmp + '/www')
www = tmp + '/www'
cfgp = www + '/config.inc.php3'

def config(adv):
    s = base
    def put(k, v):
        nonlocal s
        s, n = re.subn(r"(\$cfgServers\[1\]\['%s'\]\s*=\s*)[^;]+;" % k, lambda m: m.group(1) + v + ';', s)
        assert n == 1, k
    put('host', "'127.0.0.1'"); put('port', "'%s'" % dbport)
    put('user', "'pma_test'"); put('password', "'test_local'")
    put('stduser', "'pma_test'"); put('stdpass', "'test_local'")
    put('adv_auth', 'TRUE' if adv else 'FALSE')
    put('bookmarkdb', "'pma_ctrl'"); put('bookmarktable', "'bookmark'")
    open(cfgp, 'w', encoding='latin-1').write(s)
base = open(cfgp, encoding='latin-1').read()
# Adaptations minimales a PHP 8, appliquees a l'identique sur la COPIE de chaque version (jamais dans le depot)
libp = www + '/lib.inc.php3'
_l = open(libp, encoding='latin-1', newline='').read()
_l = _l.replace("$cfgBookmark = '';", "$cfgBookmark = array();")
_t = www + '/tbl_replace.php3'
_r = open(_t, encoding='latin-1', newline='').read().replace("reset($funcs);", "if (!isset($funcs)) { $funcs = array(); } reset($funcs);")
open(_t, 'w', encoding='latin-1', newline='').write(_r)
open(libp, 'w', encoding='latin-1', newline='').write(_l)
config(False)
s = socket.socket(); s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]; s.close()
log = open(tmp + '/php.log', 'w')
srv = subprocess.Popen(['php', '-d', 'disable_functions=extension_loaded', '-d', 'opcache.enable=0', '-d', 'log_errors=1', '-d', 'error_log=' + tmp + '/err.log', '-d', 'mysqli.allow_local_infile=On', '-S', '127.0.0.1:%d' % port, '-t', www, here + '/router.php'], stdout=log, stderr=log)
for _ in range(50):
    try: socket.create_connection(('127.0.0.1', port), .2).close(); break
    except OSError: time.sleep(.1)

class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
op = urllib.request.build_opener(NoRedir)
def req(page, get=None, post=None, headers=None, files=None):
    url = 'http://127.0.0.1:%d/%s' % (port, page)
    if get: url += '?' + urllib.parse.urlencode(get)
    data = None; h = dict(headers or {})
    if files:
        b = uuid.uuid4().hex; body = b''
        for k, v in (post or {}).items(): body += ('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n' % (b, k, v)).encode()
        for k, (fn, c) in files.items(): body += ('--%s\r\nContent-Disposition: form-data; name="%s"; filename="%s"\r\nContent-Type: text/plain\r\n\r\n%s\r\n' % (b, k, fn, c)).encode()
        data = body + ('--%s--\r\n' % b).encode(); h['Content-Type'] = 'multipart/form-data; boundary=' + b
    elif post is not None: data = urllib.parse.urlencode(post).encode()
    try: r = op.open(urllib.request.Request(url, data, h), timeout=30)
    except urllib.error.HTTPError as e: r = e
    return r.status if hasattr(r, 'status') else r.code, dict(r.headers), r.read().decode('latin-1')
_req = req
crash = []; seen = [0]
def req(*a, **k):
    r = _req(*a, **k)
    # Le journal voit aussi les erreurs masquees par la compression de la page
    lines = open(tmp + '/err.log', errors='replace').read().splitlines() if os.path.exists(tmp + '/err.log') else []
    crash.extend(l[:260] for l in lines[seen[0]:] if 'PHP Fatal' in l or 'PHP Parse' in l); seen[0] = len(lines)
    return r
def sql(q): return subprocess.run(['mariadb', '-N', '-e', q], capture_output=True, text=True).stdout.strip()
subprocess.run('mariadb < "%s/schema.sql"' % here, shell=True, check=True)
C = {'lang': 'en', 'server': '1', 'db': 'pma_demo', 'table': 'clients'}
res = []
def t(kind, name, ok, info=''):
    if crash: ok, info = False, 'PLANTAGE ' + crash[0]
    crash.clear(); res.append({'type': kind, 'test': name, 'ok': bool(ok), 'info': str(info)[:260]})
X = '"><script>alert(1)</script>'
try:
    # ---------- Sécurité : ok = attaque BLOQUÉE ----------
    secret = tmp + '/secret.txt'; open(secret, 'w').write('SECRET_LOCAL_42')
    _, _, b = req('db_readdump.php3', {**C, 'sql_file': secret}); t('secu', 'Lecture de fichier local via sql_file', 'SECRET_LOCAL_42' not in b)
    _, _, b = req('ldi_check.php3', {**C, 'btnLDI': '1', 'textfile': secret, 'into_table': 'clients', 'enclosed': '', 'escaped': '', 'line_terminator': '', 'column_name': '', 'field_terminater': ';', 'goto': 'tbl_properties.php3'})
    t('secu', 'LOAD DATA LOCAL sur un fichier non téléversé', secret not in b)
    _, _, b = req('index.php3', headers={'Host': 'x' + X}); t('secu', 'XSS via l\'en-tête Host (index)', X not in b)
    _, _, b = req('sql.php3', {**C, 'db': X, 'goto': 'x' + X, 'sql_query': 'DROP TABLE t'}); t('secu', 'XSS via db/goto (page de confirmation)', X not in b)
    _, _, b = req('sql.php3', {**C, 'pos': '0', 'dontlimitchars': X, 'sql_query': 'SELECT * FROM clients', 'goto': 'tbl_properties.php3'}); t('secu', 'XSS via dontlimitchars (barre de navigation)', X not in b)
    _, _, b = req('tbl_change.php3', {**C, 'goto': X}); t('secu', 'XSS via goto (édition de ligne)', X not in b)
    _, _, b = req('main.php3', {'lang': 'en', 'server': '1', 'message': X}); t('secu', 'XSS via message (accueil)', X not in b)
    _, _, b = req('sql.php3', {**C, 'sql_query': 'SELECT * FROM clients WHERE id=0', 'pos': '0', 'zero_rows': X, 'goto': 'tbl_properties.php3'}); t('secu', 'XSS via zero_rows (message de résultat)', X not in b and '<script>alert(1)' not in b)
    sql("CREATE TABLE pma_demo.`<img src=x onerror=alert(2)>` (a int)")
    _, _, b = req('left.php3', C); t('secu', 'XSS stockée via un nom de table (menu)', '<img src=x onerror' not in b)
    sql("DROP TABLE pma_demo.`<img src=x onerror=alert(2)>`")
    sql("DROP USER IF EXISTS 'temoin'@'localhost'; CREATE USER 'temoin'@'localhost'; INSERT INTO mysql.db (Host,Db,User) VALUES ('localhost','pma_temoin','temoin')")
    _, _, b = req('user_details.php3', {'lang': 'en', 'server': '1', 'delete': '1', 'delete_host': 'aucun', 'delete_user': "x' OR User='temoin"}); t('secu', 'Injection SQL à la suppression d\'un compte', sql("SELECT COUNT(*) FROM mysql.db WHERE User='temoin'") == '1')
    sql("DELETE FROM mysql.db WHERE User='temoin'; DROP USER IF EXISTS 'temoin'@'localhost'")
    _, _, b = req('tbl_select.php3', {**C, 'goto': X}); t('secu', 'XSS via goto (sélection)', X not in b)
    st, h, _ = req('sql.php3', {**C, 'btnDrop': 'No', 'goto': 'http://evil.example/', 'sql_query': 'x'}); t('secu', 'Redirection ouverte via goto (sql)', 'evil.example' not in h.get('Location', ''), h.get('Location'))
    st, h, _ = req('tbl_replace.php3', {**C, 'fields[nom]': 'zz', 'fields[note]': 'temp', 'goto': 'http://evil.example/'}); t('secu', 'Redirection ouverte via goto (tbl_replace)', 'evil.example' not in h.get('Location', ''), h.get('Location'))
    _, _, b = req('sql.php3', {**C, 'btnDrop': 'No', 'goto': 'phpinfo.php3', 'sql_query': 'x'}); t('secu', 'Inclusion d\'un script arbitraire via goto', 'PHP License' not in b and 'phpinfo()' not in b)
    _, _, b = req('phpinfo.php3'); t('secu', 'phpinfo() accessible sans contrôle', 'PHP License' not in b and 'phpinfo()' not in b)
    evil = {'lang': 'en', 'server': '4', 'cfgServers[4][host]': '127.0.0.1', 'cfgServers[4][port]': '1', 'cfgServers[4][connect_type]': 'tcp', 'cfgServers[4][user]': 'x', 'cfgServers[4][password]': 'y', 'cfgServers[4][verbose]': 'SRV_INJECTE'}
    _, _, b = req('main.php3', evil); t('secu', 'Injection de configuration (serveur ajouté par URL)', 'refused' not in b.lower() and 'SRV_INJECTE' not in b, b[:80])
    _, _, b = req('db_readdump.php3', {**C, 'id_bookmark': '0 OR user=0x6175747265', 'action_bookmark': '0'}); t('secu', 'Injection SQL via id_bookmark', 'secret_autre' not in b)
    config(True)
    def au(u, p): return {'Authorization': 'Basic ' + base64.b64encode((u + ':' + p).encode()).decode()}
    st, _, b = req('main.php3', {'lang': 'en'}, headers=au("x\\' OR 1=1 #", 'x')); t('secu', 'Injection SQL à la connexion (antislash)', st == 401, st)
    # ---------- Non-régression : ok = fonctionne ----------
    st, _, b = req('main.php3', {'lang': 'en'}); t('fonc', 'Auth avancée : demande d\'identifiants', st == 401, st)
    st, _, b = req('main.php3', {'lang': 'en'}, headers=au('pma_test', 'faux')); t('fonc', 'Auth avancée : mauvais mot de passe refusé', st == 401, st)
    st, _, b = req('main.php3', {'lang': 'en'}, headers=au('pma_test', 'test_local')); t('fonc', 'Auth avancée : connexion valide', st == 200 and 'Welcome' in b, st)
    sql("DROP USER IF EXISTS 'quote'@'127.0.0.1'; DROP USER IF EXISTS 'quote'@'localhost'; CREATE USER 'quote'@'127.0.0.1' IDENTIFIED BY 'l''ete'; CREATE USER 'quote'@'localhost' IDENTIFIED BY 'l''ete'; GRANT ALL ON *.* TO 'quote'@'127.0.0.1'; GRANT ALL ON *.* TO 'quote'@'localhost';")
    st, _, b = req('main.php3', {'lang': 'en'}, headers=au('quote', "l'ete")); t('fonc', 'Auth avancée : mot de passe avec apostrophe', st == 200 and 'Welcome' in b, st)
    config(False)
    for p, g, w in [('index.php3', {}, 'frameset'), ('left.php3', C, 'clients'), ('main.php3', {'lang': 'en', 'server': '1'}, 'Welcome'), ('db_details.php3', C, 'clients'), ('tbl_properties.php3', C, 'statut'), ('db_stats.php3', {'lang': 'en', 'server': '1'}, 'pma_demo'), ('db_printview.php3', C, 'clients'), ('tbl_printview.php3', C, 'statut'), ('ldi_table.php3', C, 'textfile'), ('user_details.php3', {'lang': 'en', 'server': '1'}, 'pma_test'), ('tbl_qbe.php3', {**C, 'Columns': '3', 'Rows': '2', 'Add_Col': '0', 'Add_Row': '0'}, 'clients'), ('tbl_change.php3', {**C, 'goto': 'tbl_properties.php3'}, 'fields'), ('tbl_select.php3', {**C, 'goto': 'tbl_properties.php3'}, 'param[]')]:
        st, _, b = req(p, g); t('fonc', 'Page ' + p, st == 200 and w in b and 'Fatal error' not in b, re.sub(r'<[^>]+>|\s+', ' ', b)[-120:] if w not in b else '')
    _, _, b = req('sql.php3', {**C, 'pos': '0', 'sql_query': 'SELECT * FROM clients', 'goto': 'tbl_properties.php3'}); t('fonc', 'SELECT : lignes affichées', 'Bennani' in b and 'Oasis' in b and '&lt;b&gt;html' in b)
    sql("USE pma_demo; DELETE FROM clients WHERE nom='zz'")
    hid = lambda k: re.findall(r'name="%s" value="([^"]*)"' % re.escape(k), b)
    t('fonc', 'Navigation : champs db/table/pos transmis', 'pma_demo' in hid('db') and 'clients' in hid('table') and hid('pos'), (hid('db')[:1], hid('pos')[:3]))
    _, _, b = req('tbl_change.php3', {**C, 'primary_key': ' `id` = \'2\'', 'goto': 'tbl_properties.php3'})
    m = re.findall(r'name="field_([0-9a-f]+)\[\]"', b); t('fonc', 'Édition : champs enum/set présents', len(set(m)) == 2, len(set(m)))
    import hashlib; enc = (lambda k: k.encode().hex()) if b'statut'.hex() in m else (lambda k: hashlib.md5(k.encode()).hexdigest()); f = lambda k: 'field_' + enc(k) + '[]'
    P = {**C, 'goto': 'tbl_properties.php3', 'pos': '0', 'sql_query': ''}
    _, _, b = req('tbl_replace.php3', post={**P, 'primary_key': urllib.parse.quote(" `id` = '2'"), 'submit_type': 'Save', 'fields[nom]': "L'été\\2", 'fields[statut]': '$enum$', f('statut'): 'actif', 'fields[options]': '$set$', f('options'): 'b', 'fields[note]': 'modif', 'funcs[note]': 'UCASE'})
    r = sql("SELECT nom,statut,options,note FROM pma_demo.clients WHERE id=2"); t('fonc', 'UPDATE : apostrophe, antislash, enum, set, fonction', r.split('\t')[1:] == ['actif', 'b', 'MODIF'] and r.startswith("L'"), r)
    _, _, b = req('tbl_replace.php3', post={**P, 'submit_type': 'Save', 'fields[id]': '', 'fields[nom]': 'Nouveau', 'fields[statut]': '$enum$', f('statut'): 'inactif', 'fields[options]': '$set$', 'fields[note]': 'null'})
    r = sql("SELECT nom,statut,options FROM pma_demo.clients WHERE nom='Nouveau'"); t('fonc', 'INSERT : enum et set vide', r.split('\t')[:2] == ['Nouveau', 'inactif'], r or re.sub(r'<[^>]+>|\s+', ' ', b)[-150:])
    F = lambda **k: {'%s[0]' % a: v for a, v in k.items()}
    _, _, b = req('tbl_create.php3', post={**C, 'table': 't_new', 'submit': 'Save', **F(field_name='c1', field_type='INT', field_length='11', field_attribute='UNSIGNED', field_default='', field_null='NOT NULL', field_extra='auto_increment'), 'field_name[1]': 'c2', 'field_type[1]': 'VARCHAR', 'field_length[1]': '20', 'field_attribute[1]': '', 'field_default[1]': "d'ef", 'field_null[1]': 'NOT NULL', 'field_extra[1]': '', 'field_primary[0]': '0', 'field_index[0]': '1'})
    r = sql("SHOW CREATE TABLE pma_demo.t_new"); t('fonc', 'CREATE TABLE : types, défaut, clés', 'PRIMARY KEY (`c1`)' in r and "d''ef" in r and 'KEY' in r and 'unsigned' in r, r or re.sub(r'<[^>]+>|\s+', ' ', b)[-150:])
    _, _, b = req('tbl_addfield.php3', post={**C, 'table': 't_new', 'submit': 'Save', 'after_field': 'c1', **F(field_name='c3', field_type='CHAR', field_length='5', field_attribute='', field_default='NULL', field_null='', field_extra=''), 'field_unique[0]': '0'})
    r = sql("SHOW COLUMNS FROM pma_demo.t_new"); t('fonc', 'ADD FIELD : après c1, unique', [l.split('\t')[0] for l in r.split('\n')] == ['c1', 'c3', 'c2'] and 'UNI' in r, r.replace('\n', '|'))
    _, _, b = req('tbl_alter.php3', post={**C, 'table': 't_new', 'submit': 'Save', **F(field_orig='c2', field_name='c2b', field_type='VARCHAR', field_length='30', field_attribute='', field_default="a'b", field_null='NOT NULL', field_extra='', field_default_orig='', field_length_orig='20')})
    r = sql("SHOW COLUMNS FROM pma_demo.t_new LIKE 'c2b'"); t('fonc', 'ALTER FIELD : renommage et longueur', 'varchar(30)' in r and "a'b" in r, r)
    _, _, b = req('tbl_dump.php3', post={**C, 'what': 'data', 'asfile': '1', 'use_backquotes': '1', 'drop': '1', 'limit_from': '0', 'limit_to': '0'}); t('fonc', 'Export SQL', 'CREATE TABLE `clients`' in b and 'INSERT INTO `clients`' in b and 'Bennani' in b, b[-120:])
    _, _, b = req('tbl_dump.php3', post={**C, 'what': 'data', 'asfile': '1', 'limit_from': '0', 'limit_to': '0'}); t('fonc', 'Export SQL sans guillemets inversés', 'CREATE TABLE clients (' in b, b[b.find('CREATE'):][:60])
    _, _, b = req('tbl_dump.php3', post={**C, 'what': 'csv', 'asfile': '1', 'separator': ';', 'enclosed': '"', 'escaped': '\\', 'add_character': '\\n', 'limit_from': '0', 'limit_to': '0'}); t('fonc', 'Export CSV', '"Bennani";"actif"' in b, b[:120])
    _, _, b = req('db_readdump.php3', post={**C, 'sql_query': ''}, files={'sql_file': ('d.sql', "CREATE TABLE imp (a int);\nINSERT INTO imp VALUES (7);\nINSERT INTO imp VALUES (8);\n")}); t('fonc', 'Import d\'un fichier .sql téléversé', sql('SELECT SUM(a) FROM pma_demo.imp') == '15', sql('SELECT * FROM pma_demo.imp'))
    _, _, b = req('ldi_check.php3', post={**C, 'btnLDI': '1', 'into_table': 'imp', 'enclosed': '', 'escaped': '', 'line_terminator': '\\n', 'column_name': '', 'field_terminater': ';', 'goto': 'tbl_properties.php3', 'zero_rows': 'ok'}, files={'textfile': ('d.csv', '100\n200\n')}); t('fonc', 'Import CSV téléversé (LOAD DATA)', sql('SELECT SUM(a) FROM pma_demo.imp') == '315', sql('SELECT * FROM pma_demo.imp').replace('\n', ','))
    _, _, b = req('tbl_copy.php3', post={**C, 'new_name': 'copie', 'target_db': 'pma_demo', 'what': 'data'}); t('fonc', 'Copie de table', int(sql('SELECT COUNT(*) FROM pma_demo.copie') or 0) >= 3)
    _, _, b = req('tbl_rename.php3', post={**C, 'table': 'copie', 'new_name': 'copie2'}); t('fonc', 'Renommage de table', 'copie2' in sql('SHOW TABLES FROM pma_demo'))
    st, _, b = req('sql.php3', {**C, 'table': 'copie2', 'sql_query': 'DROP TABLE copie2', 'btnDrop': 'Yes', 'goto': 'db_details.php3', 'zero_rows': 'ok'}); t('fonc', 'DROP TABLE confirmé', 'copie2' not in sql('SHOW TABLES FROM pma_demo') and st == 200, st)
    _, _, b = req('sql.php3', {**C, 'sql_query': 'DROP TABLE imp', 'goto': 'db_details.php3'}); t('fonc', 'DROP TABLE : confirmation demandée', 'btnDrop' in b and 'imp' in sql('SHOW TABLES FROM pma_demo'))
    st, _, b = req('sql.php3', {**C, 'btnDrop': 'No', 'goto': 'tbl_properties.php3', 'sql_query': 'x'}); t('fonc', 'Retour via goto légitime', st == 200 and 'statut' in b, st)
    _, _, b = req('db_readdump.php3', {**C, 'id_bookmark': '1', 'action_bookmark': '0'}); t('fonc', 'Signet : exécution', 'Bennani' in b)
    st, h, _ = req('sql.php3', post={**C, 'store_bkm': '1', 'sql_query': 'SELECT+1', 'goto': 'sql.php3?lang=en&server=1&db=pma_demo&table=clients&pos=0&sql_query=SELECT+1&id_bookmark=1', 'fields[dbase]': 'pma_demo', 'fields[user]': 'pma_test', 'fields[query]': 'SELECT+2', 'fields[label]': 'bk2'}); t('fonc', 'Signet : ajout et retour', sql("SELECT query FROM pma_ctrl.bookmark WHERE label='bk2'") == 'SELECT 2' and h.get('Location', '').startswith('sql.php3?'), h.get('Location'))
    _, _, b = req('db_create.php3', post={'lang': 'en', 'server': '1', 'db': 'pma_cree'}); t('fonc', 'Création de base', 'pma_cree' in sql('SHOW DATABASES')); sql('DROP DATABASE IF EXISTS pma_cree')
    st, h, b = req('tbl_select.php3', post={**C, 'param[0]': 'nom', 'where': '', 'fields[0]': 'Ala%', 'names[0]': 'nom', 'types[0]': 'string', 'orderField': 'nom', 'order': 'ASC', 'sessionMaxRows': '30', 'goto': 'tbl_properties.php3'}); t('fonc', 'Sélection avec critère', 'sql.php3?' in h.get('Location', '') and 'LIKE' in urllib.parse.unquote_plus(h.get('Location', '')), h.get('Location'))
finally:
    srv.terminate(); log.close()
    phplog = open(tmp + '/php.log', errors='replace').read()
fatal = sorted(set(re.findall(r'PHP (?:Fatal|Parse) error:.*', phplog)))
S = [r for r in res if r['type'] == 'secu']; N = [r for r in res if r['type'] == 'fonc']
for r in res: print('%-5s %-6s %s%s' % (r['type'], 'OK' if r['ok'] else ('FAILLE' if r['type'] == 'secu' else 'ECHEC'), r['test'], '' if r['ok'] else '   -> ' + r['info']))
print('\n%s : attaques bloquées %d/%d | non-régression %d/%d' % (ref, sum(r['ok'] for r in S), len(S), sum(r['ok'] for r in N), len(N)))
for f in fatal[:8]: print(f[:260])
json.dump(res, open(here + '/resultat-%s.json' % re.sub(r'\W+', '_', ref), 'w'), ensure_ascii=False, indent=1)
shutil.rmtree(tmp)
