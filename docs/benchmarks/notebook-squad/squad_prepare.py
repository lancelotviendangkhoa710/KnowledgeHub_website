import json, fitz
from pathlib import Path
r=Path(__file__).resolve().parent
source=json.loads((r/'squad-dev-v1.1.json').read_text(encoding='utf8'))
chosen=[]
for article in source['data']:
    for para in article['paragraphs']:
        context=para['context']
        if not context.isascii() or len(context)>2200: continue
        for qa in para['qas']:
            if qa['question'].isascii() and qa['answers'] and qa['answers'][0]['text'].isascii():
                chosen.append((article['title'],context,qa)); break
        if chosen and chosen[-1][0] == article['title']: break
    if len(chosen)>=40: break
pdf=fitz.open(); questions=[]
for i,(title,context,qa) in enumerate(chosen):
    p=pdf.new_page()
    rem=p.insert_textbox(fitz.Rect(45,45,560,790),context,fontsize=10)
    if rem<0: raise RuntimeError('Text does not fit')
    questions.append({'id':qa['id'],'question':qa['question'],'answer':qa['answers'][0]['text'],'page':i+1,'article':title})
original={x[1] for x in chosen}; extras=[]
for article in source['data'][:40]:
    added=0
    for para in article['paragraphs']:
        context=para['context']
        if context.isascii() and len(context)<=2200 and context not in original:
            original.add(context); extras.append(context)
            added+=1
            if len(extras)>=60: break
            if added>=2: break
    if len(extras)>=60: break
for context in extras:
    p=pdf.new_page()
    if p.insert_textbox(fitz.Rect(45,45,560,790),context,fontsize=10)<0: raise RuntimeError('Text does not fit')
pdf.save(r/'squad-corpus.pdf')
(r/'squad-questions.json').write_text(json.dumps(questions,ensure_ascii=False,indent=2),encoding='utf8')
print('pages',len(chosen)+len(extras),'questions',len(chosen),'articles',len(set(x[0] for x in chosen)))
