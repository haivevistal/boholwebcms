import{r,_ as s,j as e,b as Q}from"./HtmlContent-DP0-kv22.js";import{A as R,g as B,N as q,d as P,C as j,an as J,al as U,a as F}from"./admin-DGkpe_WY.js";import{P as K}from"./play-HoyilHIF.js";const z=`query Schema {
  __schema {
    queryType { name } mutationType { name }
    types { name kind description fields { name description args { name type { ...T } } type { ...T } } inputFields { name type { ...T } } enumValues { name } }
  }
}
fragment T on __Type { kind name ofType { kind name ofType { kind name ofType { kind name } } } }`;function D(n){const u=[{label:s("Site and menus"),query:`{
  site { title tagline url language }
  menuLocations { name description items { title url } }
}`},{label:s("Latest entries"),query:`query Latest($perPage: Int = 5) {
  entries(perPage: $perPage) {
    total
    nodes { id title slug url publishedAt author { name } image { url } }
  }
}`,variables:`{
  "perPage": 5
}`},{label:s("One entry by slug"),query:`query One($slug: String!) {
  entry(slug: $slug) {
    title
    seo { description noindex }
    content
    terms(taxonomy: "category") { name slug }
    comments { nodes { authorName content } }
  }
}`,variables:`{
  "slug": "hello-world"
}`},{label:s("Search"),query:`{
  search(query: "hello") { nodes { id title type url } }
}`},{label:s("Create a draft (mutation)"),query:`mutation Draft($input: EntryInput!) {
  createEntry(type: "post", input: $input) { id title status }
}`,variables:`{
  "input": { "title": "Written over GraphQL", "content": "<p>Hello!</p>", "status": "draft" }
}`}],l=n.filter(f=>!["post","page"].includes(f));return l.length&&u.splice(2,0,{label:s("Custom entry type: %s").replace("%s",l[0]),query:`{
  entries(type: "${l[0]}", perPage: 10) { nodes { id title url meta } }
}`}),u}function h(n){return n?n.kind==="NON_NULL"?`${h(n.ofType)}!`:n.kind==="LIST"?`[${h(n.ofType)}]`:n.name:""}function G({schema:n,onPick:u}){const[l,f]=r.useState(""),[g,d]=r.useState("Query");if(!n)return e.jsx("p",{className:"text-sm text-slate-500",children:s("Loading the schema…")});const y=n.types.filter(t=>!t.name.startsWith("__")&&["OBJECT","INPUT_OBJECT","ENUM","SCALAR"].includes(t.kind)),o=[n.queryType?.name,n.mutationType?.name].filter(Boolean),b=y.filter(t=>!l||t.name.toLowerCase().includes(l.toLowerCase())||(t.fields||[]).some(c=>c.name.toLowerCase().includes(l.toLowerCase()))).sort((t,c)=>o.includes(c.name)-o.includes(t.name)||t.name.localeCompare(c.name)),i=y.find(t=>t.name===g);return e.jsxs("div",{className:"space-y-3 text-sm",children:[e.jsx("input",{value:l,onChange:t=>f(t.target.value),placeholder:s("Find a type or field…"),className:"w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm"}),e.jsx("div",{className:"flex max-h-28 flex-wrap gap-1 overflow-auto",children:b.map(t=>e.jsx("button",{type:"button",onClick:()=>d(t.name),className:F("rounded px-2 py-0.5 font-mono text-xs",t.name===g?"bg-blue-600 text-white":o.includes(t.name)?"bg-blue-50 text-blue-700":"bg-slate-100 text-slate-700"),children:t.name},t.name))}),i&&e.jsxs("div",{className:"max-h-[420px] overflow-auto rounded-md border border-slate-200",children:[e.jsx("div",{className:"border-b border-slate-200 bg-slate-50 px-3 py-2 font-mono font-semibold",children:i.name}),i.description&&e.jsx("p",{className:"px-3 pt-2 text-slate-600",children:i.description}),e.jsxs("ul",{className:"divide-y divide-slate-100",children:[(i.fields||i.inputFields||[]).map(t=>e.jsxs("li",{className:"px-3 py-1.5",children:[e.jsx("button",{type:"button",className:"font-mono text-blue-700 hover:underline",onClick:()=>u(i.name,t),children:t.name}),t.args?.length>0&&e.jsxs("span",{className:"font-mono text-slate-500",children:["(",t.args.map(c=>`${c.name}: ${h(c.type)}`).join(", "),")"]}),e.jsx("span",{className:"font-mono text-slate-500",children:": "}),e.jsx("button",{type:"button",className:"font-mono text-emerald-700 hover:underline",onClick:()=>d(h(t.type).replace(/[[\]!]/g,"")),children:h(t.type)}),t.description&&e.jsx("div",{className:"text-xs text-slate-500",children:t.description})]},t.name)),(i.enumValues||[]).map(t=>e.jsx("li",{className:"px-3 py-1.5 font-mono",children:t.name},t.name))]})]})]})}function W({endpoint:n,available:u=!0,entryTypes:l=[],settingsUrl:f}){const g=r.useMemo(()=>D(l),[l]),[d,y]=r.useState(g[0].query),[o,b]=r.useState(""),[i,t]=r.useState(""),[c,v]=r.useState(null),[E,C]=r.useState(!1),[N,A]=r.useState(null),[S,k]=r.useState(""),w=a=>Q.post(n,a,{headers:{Accept:"application/json"},validateStatus:()=>!0});r.useEffect(()=>{u&&w({query:z}).then(a=>{a.data?.data?.__schema?A(a.data.data.__schema):k(a.data?.errors?.[0]?.message||a.data?.error?.message||s("Could not load the schema."))}).catch(()=>k(s("Could not load the schema.")))},[]);const $=async()=>{let a=null;if(o.trim())try{a=JSON.parse(o)}catch{v(400),t(s("The variables are not valid JSON."));return}C(!0);const x=performance.now();try{const p=await w({query:d,variables:a});v(`${p.status} · ${Math.round(performance.now()-x)} ms`),t(JSON.stringify(p.data,null,2))}catch(p){v(0),t(String(p?.message||p))}finally{C(!1)}},T=a=>{(a.ctrlKey||a.metaKey)&&a.key==="Enter"&&(a.preventDefault(),$())},L=r.useMemo(()=>{let a=null;try{a=o.trim()?JSON.parse(o):null}catch{}const x=JSON.stringify(a?{query:d,variables:a}:{query:d});return`curl -X POST '${n}' \\
  -H 'Content-Type: application/json' \\
  -H 'Authorization: Bearer YOUR_API_KEY' \\
  --data '${x.replace(/'/g,"'\\''")}'`},[d,o,n]),I=(a,x)=>{if(a!==N?.queryType?.name&&a!==N?.mutationType?.name)return;const p=a===N?.mutationType?.name?"mutation ":"",_=(x.args||[]).filter(m=>m.type.kind==="NON_NULL").map(m=>`${m.name}: $${m.name}`).join(", "),O=(x.args||[]).filter(m=>m.type.kind==="NON_NULL").map(m=>`$${m.name}: ${h(m.type)}`).join(", ");y(`${p}${O?`${p?"":"query "}Q(${O}) `:""}{
  ${x.name}${_?`(${_})`:""} {
    __typename
  }
}`)};return e.jsxs(R,{title:s("GraphQL Explorer"),children:[e.jsx(B,{title:s("GraphQL Explorer"),description:e.jsxs(e.Fragment,{children:[s("Endpoint:")," ",e.jsx("code",{children:n})," — ",s("runs as you, with your permissions.")," ",e.jsx("a",{href:f,className:"text-blue-700 hover:underline",children:s("Configuration → API")})]})}),!u&&e.jsx(q,{type:"error",className:"mb-4",children:s('The GraphQL library is not installed. Run "composer install" in the site folder.')}),e.jsx("div",{className:"mb-3 flex flex-wrap gap-2",children:g.map(a=>e.jsx(P,{variant:"secondary",size:"sm",onClick:()=>{y(a.query),b(a.variables||"")},children:a.label},a.label))}),e.jsxs("div",{className:"grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_320px]",children:[e.jsxs(j,{title:s("Query"),actions:e.jsxs(P,{size:"sm",icon:K,loading:E,onClick:$,disabled:!u,children:[s("Run")," ",e.jsx("span",{className:"ml-1 hidden text-xs opacity-70 sm:inline",children:"Ctrl+↵"})]}),children:[e.jsx("textarea",{value:d,onChange:a=>y(a.target.value),onKeyDown:T,spellCheck:!1,"aria-label":s("Query"),className:"h-80 w-full resize-y rounded-md border border-slate-300 p-2 font-mono text-xs leading-5"}),e.jsx("label",{className:"mt-3 block text-xs font-medium text-slate-600",children:s("Variables (JSON)")}),e.jsx("textarea",{value:o,onChange:a=>b(a.target.value),onKeyDown:T,spellCheck:!1,"aria-label":s("Variables (JSON)"),className:"h-24 w-full resize-y rounded-md border border-slate-300 p-2 font-mono text-xs leading-5",placeholder:"{}"})]}),e.jsx(j,{title:s("Result"),actions:c!==null&&e.jsx("span",{className:"text-xs text-slate-500",children:c}),children:e.jsx("pre",{className:"h-[27rem] overflow-auto whitespace-pre-wrap break-words rounded-md bg-slate-900 p-3 font-mono text-xs leading-5 text-slate-100",children:i||s("Press Run to see the answer.")})}),e.jsx(j,{title:e.jsxs("span",{className:"inline-flex items-center gap-1.5",children:[e.jsx(J,{className:"h-4 w-4"}),s("Schema")]}),children:S?e.jsx(q,{type:"warning",children:S}):e.jsx(G,{schema:N,onPick:I})})]}),e.jsxs(j,{title:s("From your app"),className:"mt-4",actions:e.jsx(U,{text:L,message:s("Command copied")}),children:[e.jsx("p",{className:"mb-2 text-sm text-slate-600",children:s("Create an API key on your profile (Users → Profile → API keys) and send it as a Bearer token. Read-only keys can run queries but not mutations.")}),e.jsx("pre",{className:"overflow-auto rounded-md bg-slate-100 p-3 font-mono text-xs",children:L})]})]})}export{W as default};
