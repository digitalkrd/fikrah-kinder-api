# ✅ Project TODOs

---

run this query for student activity to remove duplicate before pushing 
DELETE FROM student_activities
WHERE id NOT IN (
    SELECT MIN(id)
    FROM student_activities
    GROUP BY student_id, activity_id, school_class_id, subject_id
);
---

add food fee first semester and sewcond semester and add it in settings also make it 2 separate fee (done)

in get staff hr only get the ones that is active (done)

in staff-salary-transactions/staff-list add paid not paid dopdown filter there to get the staff has transaction in staff salary trasanction or not in the filtered year and month (done)


test e assign student after chnagig class for the same year or section 


