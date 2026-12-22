export function ProgressStrip({ percent }) {
  return (
    <div className="health-strip">
      <span className="label">Maze</span>
      <div className="health-bar"><div className="health-fill" style={{ width: `${percent}%` }} /></div>
      <span className="health-val">{percent}%</span>
    </div>
  );
}
