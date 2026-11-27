import React, {useEffect, useState} from 'react';
import {Link, useLocation} from 'react-router-dom';
import {Camera, ChevronLeft, ChevronRight, LoaderCircle} from 'lucide-react';

const dateFormat = new Intl.DateTimeFormat('ja-JP', {timeZone:'Asia/Tokyo', year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit'});
const scopeLabel = scope => scope === 'family' ? '親族向け' : scope === 'friends' ? '友人向け' : '管理者';

export default function Journal({type}) {
 const {search} = useLocation();
 const token = new URLSearchParams(search).get('token') || '';
 const downloads = type === 'downloads';
 const title = downloads ? 'ダウンロード記録' : '閲覧記録';
 const [page, setPage] = useState(1);
 const [data, setData] = useState(null);
 const [error, setError] = useState('');
 useEffect(() => {
  const controller = new AbortController();
  setData(null); setError('');
  fetch(`/api/${type}?` + new URLSearchParams({token, page}), {signal:controller.signal})
   .then(async r => {if (!r.ok) throw new Error(r.status === 403 ? '管理者用のリンクをご確認ください。' : '記録を読み込めませんでした。'); return r.json()})
   .then(setData).catch(e => {if (e.name !== 'AbortError') setError(e.message)});
  return () => controller.abort();
 }, [type, token, page]);
 const entries = data?.[type] || [];
 return <>
  <header className="topbar"><Link className="brand" to={'/admin'+search}><span className="brand-icon"><Camera size={19}/></span><span>PHOTO<span className="brand-light">SHARE</span><small>YOUR MOMENTS, KEPT CLOSE</small></span></Link><Link className="upload-nav" to={'/admin'+search}>写真の管理へ戻る</Link></header>
  <main className="journal-main">
   <Link className="journal-back" to={'/admin'+search}><ChevronLeft size={16}/> 写真の管理へ戻る</Link>
   <div className="section-kicker">{downloads ? 'DOWNLOAD JOURNAL' : 'VISITOR JOURNAL'}</div>
   <h1>{title}</h1>
   <p className="journal-description">{downloads ? '写真のダウンロード日時、名前、公開先と IP アドレスを確認できます。' : 'ゲストが入力した名前と、アクセスした日時を確認できます。'}</p>
   <nav className="journal-tabs" aria-label="記録の種類"><Link className={!downloads?'active':''} aria-current={!downloads?'page':undefined} to={'/admin/visits'+search}>閲覧記録</Link><Link className={downloads?'active':''} aria-current={downloads?'page':undefined} to={'/admin/downloads'+search}>ダウンロード記録</Link></nav>
   <section className="journal-content" aria-label={title}>
    {error ? <div className="alert" role="alert">{error}</div> : !data ? <div className="journal-loading"><LoaderCircle className="spin" size={18}/> 読み込んでいます…</div> : !entries.length ? <div className="journal-empty">まだ{title}はありません。</div> : <>
     <div className="journal-count">{data.total.toLocaleString()} 件</div>
     {downloads ? entries.map((entry,i)=><div className="download-log-entry" key={i}><div className="download-log-meta"><strong>{entry.name||'名前なし'}</strong><span>{scopeLabel(entry.scope)}</span><time dateTime={entry.downloaded_at}>{dateFormat.format(new Date(entry.downloaded_at))}</time><span>IP: {entry.ip||'不明'}</span></div><div className="download-log-photos">{entry.photos.map(photo=><span key={photo.id}>{photo.name}</span>)}</div></div>) : <><div className="log-heading"><span>お名前</span><span>ページ</span><span>日時</span></div>{entries.map((entry,i)=><div className="log-row" key={i}><strong>{entry.name}</strong><span className={'log-group '+entry.scope}>{scopeLabel(entry.scope)}</span><time dateTime={entry.visited_at}>{dateFormat.format(new Date(entry.visited_at))}</time></div>)}</>}
     <div className="log-pagination"><button disabled={data.page<=1} onClick={()=>setPage(data.page-1)} aria-label="前のページ"><ChevronLeft size={16}/></button><span>{data.page} / {data.pages}</span><button disabled={data.page>=data.pages} onClick={()=>setPage(data.page+1)} aria-label="次のページ"><ChevronRight size={16}/></button></div>
    </>}
   </section>
  </main>
 </>;
}
